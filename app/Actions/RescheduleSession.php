<?php

namespace App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RescheduleSession
{
    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['action' => $message]);
    }

    private function checkSession(\stdClass $s, string $today, bool $retro = false): void
    {
        if ($s->is_recovery_slot || (! $retro && $s->scheduled_date < $today) || ($retro && $s->scheduled_date > $today) || $s->completed_at !== null || ! in_array($s->planning_status, ['planned', 'rescheduled'], true)) {
            $this->reject('Solo puedes cambiar sesiones pendientes de hoy o de fechas futuras.');
        }
    }

    /** @return array<string,mixed> */
    private function identity(int $owner): array
    {
        return ['user_id' => $owner, 'ulid' => (string) Str::ulid(), 'created_at' => now(), 'updated_at' => now()];
    }

    private function relocate(\stdClass $s, \stdClass $week, string $date, ?string $time, int $order, bool $advance = false): void
    {
        $changes = [
            'weekly_plan_id' => $week->id, 'training_period_id' => $week->training_period_id,
            'scheduled_date' => $date, 'scheduled_time' => $time, 'order_index' => $order,
            'planning_status' => 'rescheduled', 'updated_at' => now(),
        ];
        if ($advance) {
            $changes['session_kind'] = 'advance';
            $changes['is_extraordinary'] = true;
        }
        DB::table('scheduled_sessions')->where('id', $s->id)->update($changes);
        DB::table('scheduled_session_exercises')->where('scheduled_session_id', $s->id)->whereNull('deleted_at')
            ->update(['applies_from_date' => $date, 'applies_to_date' => $date, 'updated_at' => now()]);
    }

    /** @param array<string,mixed> $data */
    public function handle(int $owner, string $today, array $data): void
    {
        DB::transaction(function () use ($owner, $today, $data) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->first();
            $weeks = DB::table('weekly_plans')->where('user_id', $owner)->whereNull('deleted_at');
            $week = (clone $weeks)->where('id', $data['week'])->first();
            abort_if(! $week, 404);
            $to = $data['date'];
            $retro = ($data['retrospective'] ?? false) && $data['action'] === 'move';
            if ($week->is_locked || $week->revision !== (int) $data['revision'] || ($retro ? $to > $today : $to < $today) || $to < $week->week_start_date || $to > $week->week_end_date) {
                $this->reject('Comprueba la fecha y recarga la semana. Puede haber cambios recientes o un bloqueo.');
            }
            $kind = $data['action'];
            $sessions = DB::table('scheduled_sessions')->where('user_id', $owner)->whereNull('deleted_at');
            $dest = (clone $sessions)->where('weekly_plan_id', $week->id)->where('scheduled_date', $to)->get();
            $from = null;
            $other = null;
            $target = null;
            $source = null;
            $touched = [$week->id];
            $nextStart = CarbonImmutable::parse($week->week_start_date, 'UTC')->addWeek()->toDateString();
            if (in_array($kind, ['move', 'advance', 'extra'], true)) {
                $source = (clone $sessions)->where('id', $data['source'] ?? 0)->first();
                abort_if(! $source, 404);
                $from = $source->scheduled_date;
                $this->checkSession($source, $today, $retro);
            }
            if ($kind !== 'move' && $dest->isNotEmpty()) {
                $this->reject('Elige un día de descanso para añadir una sesión excepcional.');
            }
            if ($kind === 'move') {
                if ($source->weekly_plan_id !== $week->id || $from === $to) {
                    $this->reject('Para mover una sesión elige otro día de la misma semana.');
                }
                if ($dest->isNotEmpty()) {
                    $other = $dest->count() === 1 ? $dest->first() : $dest->firstWhere('id', (int) ($data['target'] ?? 0));
                    if (! $other || (! empty($data['target']) && (int) $data['target'] !== $other->id)) {
                        $this->reject('Selecciona la sesión de destino que quieres intercambiar.');
                    }
                    $this->checkSession($other, $today, $retro);
                    $kind = 'swap';
                    $target = $other->id;
                    $this->relocate($other, $week, $from, $source->scheduled_time, $source->order_index);
                }
                $this->relocate($source, $week, $to, $other ? $other->scheduled_time : $source->scheduled_time, $other->order_index ?? 1);
            } elseif ($source) {
                $next = (clone $weeks)->where('week_start_date', $nextStart)->first();
                if (! $next || $next->id !== $source->weekly_plan_id || $next->is_locked || $next->revision !== (int) ($data['next_revision'] ?? 0) || $source->is_extraordinary) {
                    $this->reject('Solo puedes adelantar una sesión ordinaria pendiente de la semana siguiente. Recarga el calendario.');
                }
                if ($kind === 'advance') {
                    $this->relocate($source, $week, $to, $source->scheduled_time, 1, true);
                    $touched[] = $next->id;
                } else {
                    $target = $this->addExtra($owner, $week, $to, $kind, $source, null);
                }
            } else {
                $target = $this->addExtra($owner, $week, $to, $kind, null, (int) ($data['template'] ?? 0));
            }
            $weeks->whereIn('id', $touched)->update(['revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
            $metadata = json_encode([
                'name' => $source ? json_decode($source->snapshot, true, 512, JSON_THROW_ON_ERROR)['name'] : json_decode(DB::table('scheduled_sessions')->where('id', $target)->value('snapshot'), true, 512, JSON_THROW_ON_ERROR)['name'],
                'other' => $other ? json_decode($other->snapshot, true, 512, JSON_THROW_ON_ERROR)['name'] : null,
                'from_time' => $source?->scheduled_time, 'target_time' => $other?->scheduled_time,
            ], JSON_THROW_ON_ERROR);
            $audit = ['created_by_user_id' => $owner, 'metadata_json' => $metadata];
            DB::table('schedule_exceptions')->insert($this->identity($owner) + $audit + [
                'weekly_plan_id' => $week->id, 'scheduled_session_id' => $kind === 'swap' ? $source->id : ($target ?? $source->id),
                'exception_type' => $kind, 'effective_from_date' => $to, 'effective_to_date' => $to,
            ]);
            DB::table('reschedule_events')->insert($this->identity($owner) + $audit + [
                'source_scheduled_session_id' => $source?->id, 'target_scheduled_session_id' => $target,
                'event_type' => $kind, 'reason_code' => $retro ? 'retrospective' : 'user_request', 'before_date' => $from, 'after_date' => $to, 'occurred_at' => now(),
            ]);
        });
    }

    private function addExtra(int $owner, \stdClass $week, string $date, string $kind, ?\stdClass $source, ?int $template): int
    {
        $snapshot = ['name' => 'Entrenamiento libre', 'routine' => 'Libre', 'version' => null, 'rows' => [], 'notes' => null, 'minutes' => null];
        $version = null;
        $rows = [];
        if ($source) {
            $template = $source->session_template_id;
            $version = $source->routine_version_id;
            $snapshot = json_decode($source->snapshot, true, 512, JSON_THROW_ON_ERROR);
            $rows = DB::table('scheduled_session_exercises')->where('scheduled_session_id', $source->id)->whereNull('deleted_at')->get();
        } elseif ($kind === 'saved') {
            $choice = (new ScheduleWeek)->templates($owner)->get($template);
            if (! $choice || ($choice->starts_on && $date < $choice->starts_on) || ($choice->ends_on && $date > $choice->ends_on)) {
                $this->reject('Selecciona una plantilla disponible para esta fecha.');
            }
            $version = $choice->version;
            $json = DB::table('routine_versions')->where('id', $version)->value('snapshot');
            $snapshot = json_decode($json, true, 512, JSON_THROW_ON_ERROR)['sessions'][$choice->order_index - 1];
            $snapshot['routine'] = $choice->routine;
            $snapshot['version'] = $choice->version_number;
            $rows = DB::table('template_exercises')->where('session_template_id', $template)->whereNull('deleted_at')->get();
        } else {
            $template = null;
        }
        $id = DB::table('scheduled_sessions')->insertGetId($this->identity($owner) + [
            'weekly_plan_id' => $week->id, 'training_period_id' => $week->training_period_id,
            'scheduled_date' => $date, 'original_scheduled_date' => $date, 'scheduled_time' => $source?->scheduled_time,
            'session_template_id' => $template, 'routine_version_id' => $version, 'order_index' => 1,
            'duration_estimate_min' => $snapshot['minutes'] ?? null, 'notes' => $snapshot['notes'] ?? null,
            'session_kind' => 'extra', 'source_type' => $kind === 'free' ? 'free' : 'routine', 'is_extraordinary' => true,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
        ]);
        foreach ($rows as $row) {
            $fields = (array) $row;
            unset($fields['id'],$fields['session_template_id'],$fields['deleted_at']);
            DB::table('scheduled_session_exercises')->insert($this->identity($owner) + [
                'scheduled_session_id' => $id, 'source_template_exercise_id' => $source ? $row->source_template_exercise_id : $row->id,
                'applies_from_date' => $date, 'applies_to_date' => $date, 'change_scope' => 'only_this_day',
            ] + $fields);
        }

        return $id;
    }
}
