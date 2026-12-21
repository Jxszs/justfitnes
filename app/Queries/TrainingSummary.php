<?php

namespace App\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class TrainingSummary
{
    /** @return array<string, array{sessions:int, sets:int}> */
    public function year(int $owner, CarbonImmutable $date): array
    {
        $records = DB::table('attendance_records as a')
            ->leftJoin('workout_exercises as e', function ($join) {
                $join->on('e.workout_session_id', '=', 'a.workout_session_id')->whereNull('e.deleted_at');
            })
            ->leftJoin('workout_sets as s', function ($join) {
                $join->on('s.workout_exercise_id', '=', 'e.id')->whereNull('s.deleted_at')->where('s.is_completed', true)->where('s.set_purpose', 'work');
            })
            ->where('a.user_id', $owner)->whereNull('a.deleted_at')->whereIn('a.attendance_status', ['present', 'present_no_detail'])
            ->whereBetween('a.recorded_for_date', [$date->startOfYear()->toDateString(), $date->endOfYear()->toDateString()])
            ->groupBy('a.recorded_for_date')->selectRaw('a.recorded_for_date, count(distinct a.id) as visits, count(s.id) as series')->get();
        $days = [];
        foreach ($records as $row) {
            $days[$row->recorded_for_date] = ['sessions' => (int) $row->visits, 'sets' => (int) $row->series];
        }

        return $days;
    }

    /** @param array{string,string} $range
     * @return array<string,int>
     */
    public function plan(int $owner, array $range): array
    {
        $planned = DB::table('scheduled_sessions as s')->leftJoin('attendance_records as a', 'a.scheduled_session_id', '=', 's.id')
            ->where('s.user_id', $owner)->whereNull('s.deleted_at')->whereNull('a.deleted_at')->whereBetween('s.original_scheduled_date', $range)
            ->whereNotIn('s.session_kind', ['extra', 'recovery'])->get(['s.original_scheduled_date', 'a.recorded_for_date', 'a.attendance_status']);
        $metrics = [
            'total' => $planned->count(),
            'fulfilled' => $planned->whereIn('attendance_status', ['present', 'present_no_detail', 'recovered'])->count(),
            'onDate' => $planned->filter(fn ($p) => in_array($p->attendance_status, ['present', 'present_no_detail'], true) && $p->recorded_for_date === $p->original_scheduled_date)->count(),
            'recovered' => $planned->where('attendance_status', 'recovered')->count(),
        ];

        return $metrics;
    }

    /** @param array{string,string} $range
     * @return array<string,mixed>
     */
    public function week(int $owner, array $range): array
    {
        // The recovery date contributes attendance. The original slot contributes plan credit.
        $records = DB::table('attendance_records as a')
            ->leftJoin('scheduled_sessions as s', 's.id', '=', 'a.scheduled_session_id')
            ->leftJoin('attendance_recoveries as r', function ($join) {
                $join->on('r.recovery_attendance_record_id', '=', 'a.id')->where('r.status', 'completed');
            })
            ->where('a.user_id', $owner)->whereNull('a.deleted_at')
            ->whereBetween('a.recorded_for_date', $range)
            ->get(['a.recorded_for_date', 'a.attendance_status', 'a.declared_completion', 'a.has_detail', 'a.scheduled_session_id', 's.session_kind', 'r.id as recovery']);
        $present = $records->whereIn('attendance_status', ['present', 'present_no_detail']);
        $dates = $present->pluck('recorded_for_date')->unique()->sort()->values();
        $missed = $records->whereIn('attendance_status', ['absent', 'recovered'])->pluck('recorded_for_date')->unique()->sort()->values();

        $sets = DB::table('workout_sessions as w')
            ->join('workout_exercises as e', 'e.workout_session_id', '=', 'w.id')
            ->join('workout_sets as s', 's.workout_exercise_id', '=', 'e.id')
            ->where('w.user_id', $owner)->whereBetween('w.started_on_local_date', $range)
            ->whereIn('w.status', ['completed', 'partial'])->whereNull('w.deleted_at')->whereNull('e.deleted_at')->whereNull('s.deleted_at')
            ->where('s.is_completed', true)->where('s.set_purpose', 'work')
            ->get(['e.id', 'e.is_extra as extra_exercise', 's.is_extra', 's.actual_weight_milli', 's.actual_weight_unit', 's.actual_load_type', 's.actual_reps']);
        $volume = 0;
        foreach ($sets as $set) {
            if (in_array($set->actual_load_type, ['external', 'added'], true)) {
                $volume += ($set->actual_weight_milli ?? 0) / 1000 * ($set->actual_weight_unit === 'lb' ? 0.45359237 : 1) * ($set->actual_reps ?? 0);
            }
        }
        $exercises = $sets->unique('id');
        $targets = DB::table('workout_sessions as w')
            ->join('attendance_records as a', 'a.workout_session_id', '=', 'w.id')
            ->join('scheduled_session_exercises as target', 'target.scheduled_session_id', '=', 'w.scheduled_session_id')
            ->leftJoin('workout_exercises as e', function ($join) {
                $join->on('e.workout_session_id', '=', 'w.id')->on('e.order_index', '=', 'target.order_index')
                    ->whereNull('e.deleted_at')->where('e.is_extra', false);
            })
            ->where('w.user_id', $owner)->whereBetween('w.started_on_local_date', $range)
            ->whereIn('w.status', ['completed', 'partial'])->whereNull('w.deleted_at')
            ->where('a.has_detail', true)->whereNull('a.deleted_at')->whereNull('target.deleted_at')
            ->get(['target.target_sets_count as expected', 'e.id as performed_exercise']);
        $confirmed = $sets->where('is_extra', false)->countBy('id');
        $done = $targets->map(fn ($target) => min($target->expected, $confirmed->get($target->performed_exercise ?? 0, 0)));
        $execution = [
            'exercises' => $targets->count(),
            'completedExercises' => $targets->filter(fn ($target, $i) => $done[$i] === (int) $target->expected)->count(),
            'sets' => (int) $targets->sum('expected'),
            'completedSets' => (int) $done->sum(),
        ];

        return [
            'start' => $range[0], 'end' => $range[1],
            'plan' => $this->plan($owner, $range), 'execution' => $execution,
            'dates' => $dates, 'missed' => $missed,
            'visits' => $present->count(),
            'withoutDetail' => $present->where('has_detail', false)->count(),
            'completed' => $present->where('declared_completion', 'completed')->count(),
            'partial' => $present->where('declared_completion', 'partial')->count(),
            'extraSessions' => $present->filter(fn ($r) => ! $r->recovery && (! $r->scheduled_session_id || $r->session_kind === 'extra'))->count(),
            'sets' => $sets->count(), 'extraSets' => $sets->where('is_extra', true)->count(),
            'exercises' => $exercises->count(), 'extraExercises' => $exercises->where('extra_exercise', true)->count(),
            'volume' => round($volume, 3),
        ];
    }
}
