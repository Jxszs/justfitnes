<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CorrectWorkout
{
    public function __construct(private WorkoutTrash $trash, private WorkoutLog $writer) {}

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['history' => $message]);
    }

    /** @return array<string,mixed> */
    public function snapshot(\stdClass $log): array
    {
        $rows = DB::table('workout_exercises')->where('workout_session_id', $log->id)->whereNull('deleted_at')->orderBy('order_index')->get();
        $sets = DB::table('workout_sets')->whereIn('workout_exercise_id', $rows->pluck('id'))->whereNull('deleted_at')->orderBy('set_number')->get()->groupBy('workout_exercise_id');
        foreach ($rows as $row) {
            $row->sets = $sets->get($row->id, []);
        }

        return [
            'log' => $log, 'rows' => $rows,
            'slot_date' => DB::table('scheduled_sessions')->where('id', $log->scheduled_session_id)->value('scheduled_date'),
            'attendance' => DB::table('attendance_records')->where('workout_session_id', $log->id)->first(),
            'recovery' => DB::table('attendance_recoveries')->where('recovery_workout_session_id', $log->id)->first(),
        ];
    }

    /** @param array<string,mixed> $data */
    public function apply(int $owner, int $id, array $data, string $today): void
    {
        DB::transaction(function () use ($owner, $id, $data, $today) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->first();
            $action = $data['action'];
            $manual = $action === 'attendance';
            $query = DB::table($manual ? 'attendance_records' : 'workout_sessions')->where('id', $id)->where('user_id', $owner);
            $log = $query->lockForUpdate()->first();
            abort_if(! $log, 404);
            $type = $manual ? 'attendance_record' : 'workout_session';
            $prior = DB::table('workout_revisions')->where('user_id', $owner)->where('operation_id', $data['operation'])->first();
            if ($prior) {
                abort_unless($prior->entity_type === $type && $prior->entity_id === $id && $prior->action === $action, 409);

                return;
            }
            if ($log->version !== (int) $data['version']) {
                $this->reject('El registro cambió. Recarga el historial antes de guardar.');
            }
            if ($manual) {
                $this->attendance($log, $data);
                $before = $log;
            } else {
                abort_unless(in_array($log->status, ['completed', 'partial'], true), 404);
                if ((bool) $log->deleted_at !== in_array($action, ['restore', 'purge'], true)) {
                    $this->reject('La acción no corresponde al estado actual del entrenamiento.');
                }
                if ($action === 'purge') {
                    $this->trash->purge($log);

                    return;
                }
                $before = $this->snapshot($log);
                if ($action === 'trash') {
                    $this->trash->trash($log);
                } elseif ($action === 'restore') {
                    $this->trash->restore($log, (bool) ($data['as_free'] ?? false));
                } else {
                    $this->correct($log, $data, $today);
                    $this->refreshAttendance($query->first());
                }
            }
            (clone $query)->update(['version' => $log->version + 1, 'updated_at' => now()]);
            $after = $manual ? $query->first() : $this->snapshot($query->first());
            DB::table('workout_revisions')->insert([
                'ulid' => (string) Str::ulid(), 'user_id' => $owner, 'changed_by_user_id' => $owner, 'workout_session_id' => $manual ? null : $id,
                'entity_type' => $type, 'entity_id' => $id, 'entity_ulid' => $log->ulid, 'action' => $action, 'operation_id' => $data['operation'],
                'reason' => $data['reason'] ?? null, 'before_json' => json_encode($before, JSON_THROW_ON_ERROR), 'after_json' => json_encode($after, JSON_THROW_ON_ERROR),
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /** @param array<string,mixed> $data */
    private function attendance(\stdClass $record, array $data): void
    {
        abort_if($record->workout_session_id || $record->deleted_at || ! $record->scheduled_session_id, 404);
        $linked = DB::table('attendance_recoveries')->whereIn('status', ['completed', 'planned'])->where(fn ($q) => $q->where('original_attendance_record_id', $record->id)->orWhere('recovery_attendance_record_id', $record->id))->exists();
        if ($linked) {
            $this->reject('Esta asistencia está vinculada a una recuperación. Resuelve primero ese vínculo.');
        }
        $absent = $data['attendance'] === 'absent';
        DB::table('attendance_records')->where('id', $record->id)->update([
            'attendance_status' => $absent ? 'absent' : 'present_no_detail', 'absence_confirmed' => $absent, 'confirmed_at' => now(),
            'declared_completion' => in_array($data['attendance'], ['completed', 'partial'], true) ? $data['attendance'] : null,
        ]);
        DB::table('scheduled_sessions')->where('id', $record->scheduled_session_id)->update(['planning_status' => $absent ? 'missed' : 'attended', 'updated_at' => now()]);
    }

    /** @param array<string,mixed> $data */
    private function correct(\stdClass $log, array $data, string $today): void
    {
        $action = $data['action'];
        if ($action === 'info') {
            $date = $data['date'];
            if ($date > $today) {
                $this->reject('No puedes fechar un entrenamiento realizado en el futuro.');
            }
            $link = DB::table('attendance_recoveries')->where('recovery_workout_session_id', $log->id)->first();
            if ($link) {
                $original = DB::table('attendance_records')->where('id', $link->original_attendance_record_id)->value('recorded_for_date');
                if ($date <= $original) {
                    $this->reject('La recuperación debe seguir siendo posterior a la falta.');
                }
                DB::table('attendance_recoveries')->where('id', $link->id)->update(['recovered_on_date' => $date, 'updated_at' => now()]);
            }
            DB::table('workout_sessions')->where('id', $log->id)->update([
                'started_on_local_date' => $date, 'name' => $data['name'], 'status' => $data['status'],
                'completion_declared_by_user' => $data['status'], 'notes' => $data['notes'] ?? null,
            ]);
            if ($log->scheduled_session_id) {
                DB::table('scheduled_sessions')->where('id', $log->scheduled_session_id)->update(['planning_status' => $data['status'], 'updated_at' => now()]);
            }

            return;
        }
        if ($action === 'set') {
            $this->writer->saveSet($log, $data);
            DB::table('workout_sets')->where('id', $data['set'])->update(['set_purpose' => $data['purpose']]);

            return;
        }
        if (in_array($action, ['add', 'more'], true)) {
            $this->writer->exercise($log, $data);

            return;
        }
        $row = DB::table('workout_exercises')->where('workout_session_id', $log->id)->where('id', $data['row'])->whereNull('deleted_at')->first();
        abort_if(! $row, 404);
        $sets = DB::table('workout_sets')->where('workout_exercise_id', $row->id)->whereNull('deleted_at');
        $removed = ['deleted_at' => now(), 'updated_at' => now()];
        if ($action === 'remove_set') {
            $changed = $sets->where('id', $data['set'])->update($removed);
            abort_unless($changed === 1, 404);

            return;
        }
        if ($action === 'remove_exercise') {
            $sets->update($removed);
            DB::table('workout_exercises')->where('id', $row->id)->update($removed);

            return;
        }
        $exercise = DB::table('exercises')->where('user_id', $log->user_id)->where('id', $data['exercise'])->where('is_archived', false)->whereNull('deleted_at')->first();
        abort_if(! $exercise, 404);
        if ($exercise->tracking_mode !== $row->tracking_mode) {
            $this->reject('Las medidas no coinciden. Añade el nuevo ejercicio y sus series por separado.');
        }
        $variant = null;
        if (isset($data['variant'])) {
            $variant = DB::table('exercise_variants')->where('exercise_id', $exercise->id)->whereNull('deleted_at')->where('id', $data['variant'])->first();
            abort_if(! $variant, 404);
        }
        DB::table('workout_exercises')->where('id', $row->id)->update([
            'exercise_id' => $exercise->id, 'exercise_variant_id' => $variant?->id, 'name_snapshot' => $exercise->name, 'variant_snapshot' => $variant?->name,
            'version' => $row->version + 1, 'updated_at' => now(),
        ]);
    }

    private function refreshAttendance(\stdClass $log): void
    {
        $detail = DB::table('workout_sets as s')->join('workout_exercises as e', 'e.id', '=', 's.workout_exercise_id')
            ->where('e.workout_session_id', $log->id)->whereNull('e.deleted_at')->whereNull('s.deleted_at')->where('s.is_completed', true)->exists();
        DB::table('attendance_records')->where('workout_session_id', $log->id)->update([
            'recorded_for_date' => $log->started_on_local_date, 'declared_completion' => $log->status, 'has_detail' => $detail,
            'attendance_status' => $detail ? 'present' : 'present_no_detail', 'updated_at' => now(), 'version' => DB::raw('version + 1'),
        ]);
    }
}
