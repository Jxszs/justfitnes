<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Attendance
{
    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['attendance' => $message]);
    }

    /** @return array<string,mixed> */
    private function identity(int $owner): array
    {
        return ['user_id' => $owner, 'ulid' => (string) Str::ulid(), 'created_at' => now(), 'updated_at' => now()];
    }

    // Called in the same transaction as the workout close.
    public function finished(\stdClass $log, string $completion): void
    {
        $detail = DB::table('workout_sets as s')->join('workout_exercises as e', 'e.id', '=', 's.workout_exercise_id')
            ->where('e.workout_session_id', $log->id)->whereNull('e.deleted_at')->whereNull('s.deleted_at')
            ->where('s.is_completed', true)->exists();
        $this->record($log->user_id, $log->scheduled_session_id, $log->id, $log->started_on_local_date, $detail ? 'present' : 'present_no_detail', $completion);
    }

    private function record(int $owner, ?int $slot, ?int $workout, string $date, string $status, ?string $completion): void
    {
        $id = DB::table('attendance_records')->insertGetId($this->identity($owner) + [
            'scheduled_session_id' => $slot, 'workout_session_id' => $workout, 'attendance_status' => $status,
            'source' => $workout ? 'workout' : 'user_confirmation', 'recorded_for_date' => $date,
            'recorded_at' => now(), 'confirmed_at' => now(), 'absence_confirmed' => $status === 'absent',
            'declared_completion' => $completion, 'has_detail' => $status === 'present',
        ]);
        if ($slot && $status !== 'absent') {
            $recovery = DB::table('attendance_recoveries')->where('user_id', $owner)->where('recovery_scheduled_session_id', $slot)->where('status', 'planned')->first();
            if ($recovery) {
                $this->completeRecovery($owner, $recovery->original_attendance_record_id, $id, $workout, $date);
            }
        }
    }

    private function completeRecovery(int $owner, int $original, int $record, ?int $workout, string $date): void
    {
        $absence = DB::table('attendance_records')->where('user_id', $owner)->where('id', $original)->where('attendance_status', 'absent')->first();
        if (! $absence || $date <= $absence->recorded_for_date) {
            $this->reject('La recuperación debe ser posterior a una falta confirmada.');
        }
        $this->saveRecovery($owner, $original, [
            'recovery_attendance_record_id' => $record, 'recovery_workout_session_id' => $workout,
            'recovered_on_date' => $date, 'status' => 'completed',
        ]);
        // Keep the original date and absence confirmation even after recovery.
        DB::table('attendance_records')->where('id', $original)->update(['attendance_status' => 'recovered', 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
        DB::table('scheduled_sessions')->where('id', $absence->scheduled_session_id)->update(['planning_status' => 'recovered', 'updated_at' => now()]);
    }

    /** @param array<string,mixed> $fields */
    private function saveRecovery(int $owner, int $original, array $fields): void
    {
        $query = DB::table('attendance_recoveries')->where('user_id', $owner)->where('original_attendance_record_id', $original);
        if ($query->exists()) {
            $query->update($fields + ['updated_at' => now()]);
        } else {
            DB::table('attendance_recoveries')->insert($this->identity($owner) + $fields + ['original_attendance_record_id' => $original, 'strategy' => 'link']);
        }
    }

    /** @param array<string,mixed> $data */
    public function change(int $owner, int $slotId, string $today, array $data): void
    {
        DB::transaction(function () use ($owner, $slotId, $today, $data) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->first();
            $query = DB::table('scheduled_sessions')->where('id', $slotId)->where('user_id', $owner)->whereNull('deleted_at');
            $slot = $query->lockForUpdate()->first();
            abort_if(! $slot, 404);
            $date = $slot->scheduled_date;
            if ($date > $today || $date !== $data['date']) {
                $this->reject('Comprueba la fecha. Solo puedes confirmar sesiones de hoy o anteriores.');
            }
            $action = $data['action'];
            $absence = DB::table('attendance_records')->where('scheduled_session_id', $slotId)->where('user_id', $owner)->first();
            if (in_array($action, ['present', 'absent'], true)) {
                if ($absence || $slot->completed_at || ! in_array($slot->planning_status, ['planned', 'rescheduled'], true)) {
                    $this->reject('Esta cita ya tiene un registro o un entrenamiento abierto.');
                }
                $missed = $action === 'absent';
                if ($missed && $slot->is_recovery_slot) {
                    $this->reject('Cancela la recuperación desde la falta original.');
                }
                $this->record($owner, $slotId, null, $date, $missed ? 'absent' : 'present_no_detail', $missed ? null : ($data['completion'] ?? null));
                $query->update(['planning_status' => $missed ? 'missed' : 'attended', 'updated_at' => now()]);
                DB::table('weekly_plans')->where('id', $slot->weekly_plan_id)->increment('revision');

                return;
            }
            if (! $absence || $absence->attendance_status !== 'absent') {
                $this->reject('Selecciona una falta confirmada sin recuperar.');
            }
            $pending = DB::table('attendance_recoveries')->where('original_attendance_record_id', $absence->id)->where('status', 'planned')->first();
            if ($action === 'cancel') {
                if (! $pending) {
                    $this->reject('No hay una recuperación programada.');
                }
                $this->cancel($owner, $pending);

                return;
            }
            if ($pending) {
                $this->reject('Ya existe una recuperación programada.');
            }
            if ($action === 'link') {
                $record = DB::table('attendance_records')->where('user_id', $owner)->where('id', $data['record'])
                    ->whereNull('scheduled_session_id')->whereNotNull('workout_session_id')->whereNull('deleted_at')
                    ->whereIn('attendance_status', ['present', 'present_no_detail'])->where('recorded_for_date', '<=', $today)->first();
                abort_if(! $record, 404);
                if (DB::table('attendance_recoveries')->where('recovery_attendance_record_id', $record->id)->exists()) {
                    $this->reject('Este entrenamiento ya se utilizó como recuperación.');
                }
                $this->saveRecovery($owner, $absence->id, ['recovered_on_date' => $record->recorded_for_date, 'strategy' => 'link', 'status' => 'planned']);
                $this->completeRecovery($owner, $absence->id, $record->id, $record->workout_session_id, $record->recorded_for_date);

                return;
            }
            $to = $data['destination'];
            if ($to <= $date) {
                $this->reject('Elige una fecha posterior a la falta.');
            }
            $this->book($owner, $slot, $absence->id, $to);
        });
    }

    private function book(int $owner, \stdClass $slot, int $original, string $date): void
    {
        $week = DB::table('weekly_plans')->where('user_id', $owner)->whereNull('deleted_at')->where('is_locked', false)
            ->where('week_start_date', '<=', $date)->where('week_end_date', '>=', $date)->first();
        if (! $week) {
            $this->reject('Elige una fecha de una semana planificada y desbloqueada.');
        }
        $dest = DB::table('scheduled_sessions')->where('user_id', $owner)->where('scheduled_date', $date)->whereNull('deleted_at');
        if ($dest->count() >= 4) {
            $this->reject('Esa fecha ya tiene cuatro sesiones.');
        }
        $id = DB::table('scheduled_sessions')->insertGetId($this->identity($owner) + [
            'weekly_plan_id' => $week->id, 'training_period_id' => $week->training_period_id,
            'routine_version_id' => $slot->routine_version_id, 'session_template_id' => $slot->session_template_id,
            'moved_from_session_id' => $slot->id, 'original_scheduled_date' => $slot->scheduled_date, 'scheduled_date' => $date,
            'session_kind' => 'recovery', 'is_recovery_slot' => true, 'is_extraordinary' => true, 'source_type' => $slot->source_type,
            'order_index' => 1 + (int) $dest->max('order_index'), 'duration_estimate_min' => $slot->duration_estimate_min,
            'snapshot' => $slot->snapshot, 'notes' => $slot->notes,
        ]);
        $targets = DB::table('scheduled_session_exercises')->where('scheduled_session_id', $slot->id)->whereNull('deleted_at')->get();
        foreach ($targets as $target) {
            $row = (array) $target;
            unset($row['id']);
            DB::table('scheduled_session_exercises')->insert($this->identity($owner) + [
                'scheduled_session_id' => $id, 'applies_from_date' => $date, 'applies_to_date' => $date, 'change_scope' => 'only_this_day',
            ] + $row);
        }
        $this->saveRecovery($owner, $original, ['recovery_scheduled_session_id' => $id, 'recovered_on_date' => $date, 'strategy' => 'reschedule', 'status' => 'planned']);
        DB::table('weekly_plans')->where('id', $week->id)->increment('revision');
    }

    private function cancel(int $owner, \stdClass $pending): void
    {
        $query = DB::table('scheduled_sessions')->where('user_id', $owner)->where('id', $pending->recovery_scheduled_session_id)->whereNull('deleted_at');
        $slot = $query->first();
        if (! $slot || $slot->planning_status !== 'planned') {
            $this->reject('No se puede cancelar una recuperación iniciada.');
        }
        $deleted = ['deleted_at' => now(), 'updated_at' => now()];
        $query->update($deleted);
        DB::table('scheduled_session_exercises')->where('scheduled_session_id', $slot->id)->update($deleted);
        DB::table('attendance_recoveries')->where('id', $pending->id)->update(['status' => 'cancelled', 'recovery_scheduled_session_id' => null, 'updated_at' => now()]);
        DB::table('weekly_plans')->where('id', $slot->weekly_plan_id)->increment('revision');
    }
}
