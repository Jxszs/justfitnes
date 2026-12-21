<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkoutTrash
{
    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['history' => $message]);
    }

    public function trash(\stdClass $log): void
    {
        $now = now();
        $record = DB::table('attendance_records')->where('workout_session_id', $log->id);
        $link = DB::table('attendance_recoveries')->where('recovery_workout_session_id', $log->id)->where('status', 'completed')->first();
        if ($link) {
            $origin = DB::table('attendance_records')->where('id', $link->original_attendance_record_id);
            $originalSlot = $origin->value('scheduled_session_id');
            $origin->update(['attendance_status' => 'absent', 'version' => DB::raw('version + 1'), 'updated_at' => $now]);
            DB::table('scheduled_sessions')->where('id', $originalSlot)->update(['planning_status' => 'missed', 'updated_at' => $now]);
            DB::table('attendance_recoveries')->where('id', $link->id)->update([
                'status' => 'cancelled', 'recovery_workout_session_id' => null, 'recovery_attendance_record_id' => null,
                'recovery_scheduled_session_id' => null, 'updated_at' => $now,
            ]);
        }
        $record->update(['scheduled_session_id' => null, 'deleted_at' => $now, 'updated_at' => $now]);
        if ($log->scheduled_session_id) {
            $slot = DB::table('scheduled_sessions')->where('id', $log->scheduled_session_id);
            $week = $slot->value('weekly_plan_id');
            $slot->update(['completed_at' => null, 'planning_status' => $log->prior_planning_status ?? 'planned', 'deleted_at' => $link ? $now : null, 'updated_at' => $now]);
            DB::table('weekly_plans')->where('id', $week)->increment('revision');
        }
        DB::table('workout_sessions')->where('id', $log->id)->update([
            'deleted_at' => $now, 'deleted_by_user_id' => $log->user_id, 'purge_after_at' => $now->copy()->addDays(30),
        ]);
    }

    public function restore(\stdClass $log, bool $asFree): void
    {
        $old = DB::table('workout_revisions')->where('workout_session_id', $log->id)->where('action', 'trash')->orderByDesc('id')->value('before_json');
        $state = json_decode($old, true, 512, JSON_THROW_ON_ERROR);
        $link = $state['recovery'] ?? null;
        $record = DB::table('attendance_records')->where('workout_session_id', $log->id);
        $slotId = $asFree ? null : $log->scheduled_session_id;
        if ($slotId) {
            $slot = DB::table('scheduled_sessions')->where('user_id', $log->user_id)->where('id', $slotId)->first();
            if (! $slot || (! $link && $slot->deleted_at) || ! in_array($slot->planning_status, ['planned', 'rescheduled'], true)
            || $slot->scheduled_date !== $state['slot_date'] || DB::table('attendance_records')->where('scheduled_session_id', $slotId)->exists()) {
                $this->reject('La cita cambió o ya tiene otro registro. Puedes restaurar el entrenamiento como libre.');
            }
            if ($link && DB::table('scheduled_sessions')->where('user_id', $log->user_id)->where('scheduled_date', $slot->scheduled_date)->whereNull('deleted_at')->count() >= 4) {
                $this->reject('El día ya tiene cuatro sesiones. Puedes restaurar como libre.');
            }
            DB::table('scheduled_sessions')->where('id', $slotId)->update(['planning_status' => $log->status, 'completed_at' => $log->finished_at, 'deleted_at' => null, 'updated_at' => now()]);
            DB::table('weekly_plans')->where('id', $slot->weekly_plan_id)->increment('revision');
        }
        if ($link && ! $asFree) {
            $original = DB::table('attendance_records')->where('id', $link['original_attendance_record_id'])->where('user_id', $log->user_id)->first();
            $recovery = DB::table('attendance_recoveries')->where('id', $link['id'])->where('status', 'cancelled');
            if (! $original || $original->attendance_status !== 'absent' || ! $recovery->exists()) {
                $this->reject('La falta tiene otra resolución. Puedes restaurar el entrenamiento como libre.');
            }
            $recovery->update(['recovery_scheduled_session_id' => $slotId, 'recovery_workout_session_id' => $log->id, 'recovery_attendance_record_id' => $record->value('id'),
                'strategy' => $link['strategy'], 'recovered_on_date' => $log->started_on_local_date, 'status' => 'completed', 'updated_at' => now()]);
            DB::table('attendance_records')->where('id', $original->id)->update(['attendance_status' => 'recovered', 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
            DB::table('scheduled_sessions')->where('id', $original->scheduled_session_id)->update(['planning_status' => 'recovered', 'updated_at' => now()]);
        }
        $record->update(['scheduled_session_id' => $slotId, 'deleted_at' => null, 'updated_at' => now()]);
        $changes = ['deleted_at' => null, 'deleted_by_user_id' => null, 'purge_after_at' => null];
        if ($asFree) {
            $changes += ['scheduled_session_id' => null, 'session_template_id' => null, 'routine_version_id' => null, 'execution_kind' => 'free', 'prior_planning_status' => null];
        }
        DB::table('workout_sessions')->where('id', $log->id)->update($changes);
    }

    // The caller holds the owner and workout locks. Children and revisions cascade.
    public function purge(\stdClass $log): void
    {
        if (! $log->deleted_at) {
            $this->reject('Primero envía el entrenamiento a la papelera.');
        }
        DB::table('attendance_records')->where('workout_session_id', $log->id)->whereNotNull('deleted_at')->delete();
        DB::table('workout_sessions')->where('id', $log->id)->whereNotNull('deleted_at')->delete();
    }

    public function expire(): int
    {
        $count = 0;
        DB::table('workout_sessions')->whereNotNull('deleted_at')->where('purge_after_at', '<=', now())->chunkById(100, function ($items) use (&$count) {
            foreach ($items as $item) {
                DB::transaction(function () use ($item, &$count) {
                    DB::table('users')->where('id', $item->user_id)->lockForUpdate()->first();
                    $log = DB::table('workout_sessions')->where('id', $item->id)->whereNotNull('deleted_at')->where('purge_after_at', '<=', now())->lockForUpdate()->first();
                    if ($log) {
                        $this->purge($log);
                        $count++;
                    }
                });
            }
        });

        return $count;
    }
}
