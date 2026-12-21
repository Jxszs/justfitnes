<?php

namespace App\Actions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkoutLog
{
    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['workout' => $message]);
    }

    /** @return array<string,mixed> */
    private function identity(int $owner): array
    {
        return ['user_id' => $owner, 'ulid' => (string) Str::ulid(), 'created_at' => now(), 'updated_at' => now()];
    }

    public function start(User $user, ?int $slotId, string $zone, string $operation, bool $retrospective = false): int
    {
        return DB::transaction(function () use ($user, $slotId, $zone, $operation, $retrospective) {
            $owner = $user->id;
            DB::table('users')->where('id', $owner)->lockForUpdate()->first();
            $logs = DB::table('workout_sessions')->where('user_id', $owner);
            $existing = (clone $logs)->where('client_operation_id', $operation)->value('id');
            if ($existing) {
                return $existing;
            }
            $today = CarbonImmutable::today($zone)->toDateString();
            $slot = null;
            $plan = null;
            if ($slotId !== null) {
                $slot = DB::table('scheduled_sessions')->where('user_id', $owner)->where('id', $slotId)->whereNull('deleted_at')->lockForUpdate()->first();
                abort_if(! $slot, 404);
                $existing = $logs->where('scheduled_session_id', $slotId)->where('status', '!=', 'discarded')->whereNull('deleted_at')->value('id');
                if ($existing) {
                    return $existing;
                }
                if (($slot->scheduled_date !== $today && (! $retrospective || $slot->scheduled_date > $today)) || $slot->completed_at || ! in_array($slot->planning_status, ['planned', 'rescheduled'], true)) {
                    $this->reject('Selecciona una sesión pendiente de hoy o registra una fecha pasada desde Calendario.');
                }
                $plan = json_decode($slot->snapshot, true, 512, JSON_THROW_ON_ERROR);
                DB::table('scheduled_sessions')->where('id', $slotId)->update(['planning_status' => 'in_progress', 'updated_at' => now()]);
                DB::table('weekly_plans')->where('id', $slot->weekly_plan_id)->increment('revision');
            }
            $id = DB::table('workout_sessions')->insertGetId($this->identity($owner) + [
                'scheduled_session_id' => $slotId, 'session_template_id' => $slot?->session_template_id, 'routine_version_id' => $slot?->routine_version_id,
                'name' => $plan['name'] ?? 'Entrenamiento libre', 'execution_kind' => $slot && $slot->scheduled_date < $today ? 'retrospective' : ($slot->session_kind ?? 'free'),
                'prior_planning_status' => $slot?->planning_status, 'started_at' => now(), 'local_timezone' => $zone,
                'started_on_local_date' => $slot->scheduled_date ?? $today, 'client_operation_id' => $operation, 'last_synced_at' => now(),
            ]);
            if ($slot) {
                $targets = DB::table('scheduled_session_exercises')->where('scheduled_session_id', $slotId)->where('user_id', $owner)->whereNull('deleted_at')->orderBy('order_index')->get();
                foreach ($targets as $target) {
                    $row = $plan['rows'][$target->order_index - 1];
                    $exercise = DB::table('workout_exercises')->insertGetId($this->identity($owner) + [
                        'workout_session_id' => $id, 'exercise_id' => $target->exercise_id, 'exercise_variant_id' => $target->exercise_variant_id,
                        'template_exercise_id' => $target->source_template_exercise_id, 'name_snapshot' => $row['label'],
                        'variant_snapshot' => $row['variant_name'] ?? null, 'tracking_mode' => $row['mode'], 'order_index' => $target->order_index,
                        'notes' => $target->notes, 'block_type' => $target->block_type,
                    ]);
                    $sets = [];
                    for ($n = 1; $n <= $target->target_sets_count; $n++) {
                        $sets[] = $this->identity($owner) + [
                            'workout_exercise_id' => $exercise, 'set_number' => $n, 'measurement_type' => $row['mode'],
                            'planned_reps_min' => $target->target_reps_min, 'planned_reps_max' => $target->target_reps_max,
                            'planned_weight_milli' => $target->target_weight_milli, 'planned_weight_unit' => $target->target_weight_unit,
                            'planned_duration_seconds' => $target->target_duration_seconds, 'planned_distance' => $row['distance'] ?? null,
                            'planned_distance_unit' => $row['distance_unit'] ?? null,
                        ];
                    }
                    DB::table('workout_sets')->insert($sets);
                }
            }

            return $id;
        });
    }

    /** @param array<string,mixed> $data */
    public function apply(int $owner, int $id, array $data): int
    {
        return DB::transaction(function () use ($owner, $id, $data) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->first();
            $query = DB::table('workout_sessions')->where('id', $id)->where('user_id', $owner)->whereNull('deleted_at');
            $log = $query->lockForUpdate()->first();
            abort_if(! $log, 404);
            $op = $data['operation'];
            $prior = DB::table('workout_operations')->where('workout_session_id', $id)->where('operation_id', $op)->value('version');
            if ($prior) {
                return $prior;
            }
            if ($log->version !== (int) $data['version']) {
                logger()->notice('Workout sync conflict', ['workout' => $id, 'version' => $data['version']]);
                abort(409, 'Hay cambios en otra pestaña o dispositivo.');
            }
            $action = $data['action'];
            $running = $log->status === 'in_progress';
            if (! $running && ($log->status !== 'paused' || ! in_array($action, ['resume', 'completed', 'partial', 'discarded'], true))) {
                $this->reject('Esta sesión no admite cambios en su estado actual.');
            }
            $changes = ['source_device_id' => $data['device'] ?? $log->source_device_id, 'version' => $log->version + 1, 'updated_at' => now(), 'last_synced_at' => now()];
            if ($action === 'set') {
                $this->saveSet($log, $data);
            } elseif ($action === 'remove_set') {
                $this->removeSet($log, $data['set']);
            } elseif (in_array($action, ['add', 'replace', 'more'], true)) {
                $this->exercise($log, $data);
            } elseif ($action === 'notes') {
                $changes['notes'] = $data['notes'] ?? null;
            } elseif ($action === 'resume') {
                if ($running) {
                    $this->reject('La sesión ya está en curso.');
                }
                $changes += ['status' => 'in_progress', 'resumed_at' => now()];
            } else {
                $since = CarbonImmutable::parse($log->resumed_at ?? $log->started_at);
                $end = CarbonImmutable::now();
                if (isset($data['ended_at']) && in_array($action, ['completed', 'partial', 'discarded'], true)) {
                    $timestamp = (int) $data['ended_at'];
                    if ($timestamp >= $since->getTimestamp() && $timestamp <= $end->getTimestamp()) {
                        $end = $end->setTimestamp($timestamp);
                    }
                }
                if ($running && $log->execution_kind !== 'retrospective') {
                    $changes['duration_seconds'] = $log->duration_seconds + max(0, $end->getTimestamp() - $since->getTimestamp());
                }
                if ($action === 'pause') {
                    $changes += ['status' => 'paused', 'paused_at' => now()];
                } else {
                    $discard = $action === 'discarded';
                    $changes += ['status' => $action, 'finished_at' => $end, 'completion_declared_by_user' => $discard ? null : $action];
                    if ($log->scheduled_session_id) {
                        DB::table('scheduled_sessions')->where('user_id', $owner)->where('id', $log->scheduled_session_id)->update([
                            'planning_status' => $discard ? $log->prior_planning_status : $action, 'completed_at' => $discard ? null : $end, 'updated_at' => now(),
                        ]);
                    }
                }
            }
            if (in_array($action, ['completed', 'partial'], true)) {
                (new Attendance)->finished($log, $action);
            }
            $query->update($changes);
            DB::table('workout_operations')->insert(['workout_session_id' => $id, 'operation_id' => $op, 'version' => $changes['version'], 'action' => $action, 'created_at' => now()]);

            return $changes['version'];
        });
    }

    /** @param array<string,mixed> $data */
    public function exercise(\stdClass $log, array $data): void
    {
        $owner = $log->user_id;
        $rows = DB::table('workout_exercises')->where('workout_session_id', $log->id)->whereNull('deleted_at');
        $row = null;
        if ($data['action'] !== 'add') {
            $row = (clone $rows)->where('id', $data['row'])->first();
            abort_if(! $row, 404);
        }
        $number = 1;
        $copies = 1;
        if ($data['action'] === 'more') {
            $id = $row->id;
            $mode = $row->tracking_mode;
            $number = 1 + (int) DB::table('workout_sets')->where('workout_exercise_id', $id)->max('set_number');
            if ($number > 100) {
                $this->reject('Se alcanzó el máximo de series del ejercicio.');
            }
        } else {
            $exercise = DB::table('exercises')->where('id', $data['exercise'])->where('user_id', $owner)->where('is_archived', false)->whereNull('deleted_at')->first();
            abort_if(! $exercise, 404);
            $variant = null;
            if (isset($data['variant'])) {
                $variant = DB::table('exercise_variants')->where('exercise_id', $exercise->id)->where('id', $data['variant'])->whereNull('deleted_at')->first();
                abort_if(! $variant, 404);
            }
            if ($row) {
                if (DB::table('workout_sets')->where('workout_exercise_id', $row->id)->where('is_completed', true)->whereNull('deleted_at')->exists()) {
                    $this->reject('Ya hay series confirmadas. Añade el nuevo ejercicio como extra.');
                }
                $originalSets = DB::table('workout_sets')->where('workout_exercise_id', $row->id)->whereNull('deleted_at');
                $copies = max(1, (clone $originalSets)->where('is_extra', false)->count());
                $originalSets->update(['deleted_at' => now(), 'updated_at' => now()]);
                DB::table('workout_exercises')->where('id', $row->id)->update(['deleted_at' => now()]);
            }
            $mode = $exercise->tracking_mode;
            $id = DB::table('workout_exercises')->insertGetId($this->identity($owner) + [
                'workout_session_id' => $log->id, 'exercise_id' => $exercise->id, 'exercise_variant_id' => $variant?->id,
                'original_exercise_id' => $row->original_exercise_id ?? $row->exercise_id ?? null, 'name_snapshot' => $exercise->name,
                'variant_snapshot' => $variant?->name, 'tracking_mode' => $mode, 'order_index' => $row->order_index ?? (1 + (int) $rows->max('order_index')),
                'is_extra' => $row->is_extra ?? true, 'is_substitution' => $row !== null, 'substitution_reason' => $row ? ($data['reason'] ?? null) : null,
            ]);
        }
        for ($offset = 0; $offset < $copies; $offset++) {
            DB::table('workout_sets')->insert($this->identity($owner) + [
                'workout_exercise_id' => $id, 'set_number' => $number + $offset, 'measurement_type' => $mode,
                'set_purpose' => $data['purpose'] ?? 'work', 'is_extra' => $data['action'] !== 'replace' || (bool) ($row->is_extra ?? false),
            ]);
        }
    }

    private function removeSet(\stdClass $log, int $id): void
    {
        $set = DB::table('workout_sets as s')->join('workout_exercises as e', 'e.id', '=', 's.workout_exercise_id')
            ->where('e.workout_session_id', $log->id)->where('s.id', $id)
            ->whereNull('s.deleted_at')->whereNull('e.deleted_at')->first(['s.id', 's.is_completed']);
        abort_if(! $set, 404);
        if ($set->is_completed) {
            $this->reject('Desmarca la serie antes de quitarla.');
        }
        DB::table('workout_sets')->where('id', $set->id)->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    /** @param array<string,mixed> $data */
    public function saveSet(\stdClass $log, array $data): void
    {
        $set = DB::table('workout_sets as s')->join('workout_exercises as e', 'e.id', '=', 's.workout_exercise_id')
            ->where('e.workout_session_id', $log->id)->where('s.id', $data['set'])->whereNull('s.deleted_at')->whereNull('e.deleted_at')->first(['s.*']);
        abort_if(! $set, 404);
        $mode = $set->measurement_type;
        $confirm = (bool) $data['done'];
        $load = $data['load'] ?? 'external';
        $weight = str_contains($mode, 'weight') && $load !== 'bodyweight';
        if ($confirm && ((str_contains($mode, 'reps') && ! isset($data['reps'])) || ($weight && ! isset($data['weight'])) ||
        (str_contains($mode, 'duration') && ! isset($data['seconds'])) || (str_contains($mode, 'distance') && ! isset($data['distance'])))) {
            $this->reject('Completa las medidas de la serie antes de confirmarla.');
        }
        $milli = null;
        if ($weight && isset($data['weight'])) {
            $parts = explode('.', (string) $data['weight']);
            $milli = (int) $parts[0] * 1000 + (int) str_pad($parts[1] ?? '', 3, '0');
        }
        DB::table('workout_sets')->where('id', $set->id)->update([
            'actual_reps' => str_contains($mode, 'reps') ? ($data['reps'] ?? null) : null,
            'actual_weight_milli' => $milli, 'actual_weight_unit' => $milli !== null ? $data['unit'] : null,
            'actual_load_type' => $load, 'actual_load_scope' => $data['scope'] ?? 'total',
            'actual_duration_seconds' => str_contains($mode, 'duration') ? ($data['seconds'] ?? null) : null,
            'actual_distance' => str_contains($mode, 'distance') ? ($data['distance'] ?? null) : null,
            'actual_distance_unit' => str_contains($mode, 'distance') ? $data['distance_unit'] : null,
            'side' => $data['side'] ?? 'both', 'is_unilateral' => ($data['side'] ?? 'both') !== 'both',
            'reached_failure' => $data['failure'] ?? false, 'notes' => $data['notes'] ?? null,
            'is_completed' => $confirm, 'completed_at' => $confirm ? ($set->completed_at ?? now()) : null,
            'is_precopied' => $data['copied'] ?? false, 'version' => $set->version + 1,
            'client_operation_id' => $data['operation'], 'updated_at' => now(),
        ]);
    }
}
