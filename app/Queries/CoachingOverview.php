<?php

namespace App\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class CoachingOverview
{
    /** @return Collection<int, stdClass> */
    public function invitations(int $athlete, ?string $verifiedEmail): Collection
    {
        return DB::table('coaching_links as l')->join('users as c', 'c.id', '=', 'l.coach_id')
            ->where('l.status', 'pending')->where('l.expires_at', '>', now())
            ->where(function ($query) use ($athlete, $verifiedEmail) {
                $query->where('l.athlete_id', $athlete);
                if ($verifiedEmail !== null) {
                    $query->orWhere(fn ($email) => $email->whereNull('l.athlete_id')->where('l.invite_email', $verifiedEmail));
                }
            })->orderByDesc('l.id')->get(['l.id', 'c.name']);
    }

    /** @return Collection<int, stdClass> */
    public function sent(int $coach): Collection
    {
        return DB::table('coaching_links as l')->leftJoin('users as a', 'a.id', '=', 'l.athlete_id')
            ->where('l.coach_id', $coach)
            ->where(fn ($query) => $query->where('l.status', 'active')
                ->orWhere(fn ($pending) => $pending->where('l.status', 'pending')->where('l.expires_at', '>', now())))
            ->orderByDesc('l.id')->get([
                'l.id', 'l.status', 'l.invite_email', DB::raw("CASE WHEN l.status = 'active' THEN a.name ELSE NULL END AS name"),
                DB::raw("CASE WHEN l.status = 'pending' THEN a.coaching_code ELSE NULL END AS code"),
            ]);
    }

    /** @return Collection<int, stdClass> */
    public function coaches(int $athlete): Collection
    {
        return DB::table('coaching_links as l')->join('users as c', 'c.id', '=', 'l.coach_id')
            ->where('l.athlete_id', $athlete)->where('l.status', 'active')
            ->orderBy('c.name')->get(['l.id', 'c.name', 'l.view_calendar', 'l.view_history', 'l.propose_plans']);
    }

    private function proposalQuery(): Builder
    {
        return DB::table('coaching_proposals as p')->join('coaching_links as l', 'l.id', '=', 'p.coaching_link_id')
            ->where('l.status', 'active')->orderByDesc('p.id');
    }

    /** @return list<array<string, mixed>> */
    public function inbox(int $athlete): array
    {
        return array_values($this->proposalQuery()->join('users as c', 'c.id', '=', 'l.coach_id')->where('l.athlete_id', $athlete)
            ->where('l.propose_plans', true)->where(fn ($query) => $query->where('p.kind', 'routine')->orWhere('l.view_calendar', true))
            ->reorder()->orderByRaw("CASE WHEN p.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('p.id')->limit(40)
            ->get(['p.id', 'p.kind', 'p.title', 'p.note', 'p.status', 'p.payload', 'c.name as coach', 'l.id as link'])
            ->map(function ($row) {
                $payload = json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR);
                unset($row->payload);
                $result = (array) $row;
                if ($row->kind === 'move') {
                    return $result + ['from' => $payload['from'], 'date' => $payload['date']];
                }

                return $result + [
                    'goal' => $payload['routine']['goal'] ?? null,
                    'sessions' => array_map(fn ($session) => [
                        'name' => $session['name'], 'notes' => $session['notes'] ?? null,
                        'rows' => array_map(fn ($item) => [
                            'name' => $payload['catalog'][$item['exercise']]['attributes']['name'],
                            'variant' => $payload['catalog'][$item['exercise']]['variants'][$item['variant'] ?? 0]['name'] ?? null,
                            'sets' => $item['sets'], 'min' => $item['min'] ?? null, 'max' => $item['max'] ?? null,
                            'weight' => $item['weight'] ?? null, 'unit' => $item['unit'],
                            'seconds' => $item['seconds'] ?? null, 'rest' => $item['rest'] ?? null,
                            'distance' => $item['distance'] ?? null, 'distanceUnit' => $item['distance_unit'], 'notes' => $item['notes'] ?? null,
                        ], $session['rows']),
                    ], $payload['routine']['sessions']),
                ];
            })->all());
    }

    /** @return list<array<string, mixed>> */
    public function agenda(int $athlete, CarbonImmutable $start, string $today): array
    {
        return array_values(DB::table('scheduled_sessions as s')->join('weekly_plans as w', 'w.id', '=', 's.weekly_plan_id')
            ->where('s.user_id', $athlete)->where('w.user_id', $athlete)->whereNull('s.deleted_at')->whereNull('w.deleted_at')
            ->whereBetween('s.scheduled_date', [$start->toDateString(), $start->addDays(6)->toDateString()])
            ->orderBy('s.scheduled_date')->orderBy('s.scheduled_time')->orderBy('s.order_index')
            ->get(['s.id', 's.scheduled_date', 's.scheduled_time', 's.planning_status', 's.snapshot', 's.completed_at', 's.is_recovery_slot', 'w.is_locked', 'w.week_start_date', 'w.week_end_date'])
            ->map(function ($slot) use ($today) {
                return [
                    'id' => $slot->id, 'date' => $slot->scheduled_date, 'time' => $slot->scheduled_time,
                    'status' => $slot->planning_status, 'name' => json_decode($slot->snapshot, true, 512, JSON_THROW_ON_ERROR)['name'],
                    'movable' => ! $slot->is_locked && ! $slot->is_recovery_slot && $slot->completed_at === null
                        && $slot->scheduled_date >= $today && in_array($slot->planning_status, ['planned', 'rescheduled'], true),
                    'min' => max($today, $slot->week_start_date), 'max' => $slot->week_end_date,
                ];
            })->all());
    }

    /** @return array<string, mixed> */
    public function history(int $athlete, int $page): array
    {
        $logs = DB::table('workout_sessions')->where('user_id', $athlete)->whereNull('deleted_at')
            ->whereIn('status', ['completed', 'partial'])->orderByDesc('started_on_local_date')->orderByDesc('id')
            ->simplePaginate(15, ['id', 'name', 'status', 'started_on_local_date as date'], 'history_page', $page);
        $items = collect($logs->items());
        $rows = DB::table('workout_exercises')->where('user_id', $athlete)->whereNull('deleted_at')
            ->whereIn('workout_session_id', $items->pluck('id'))->orderBy('order_index')
            ->get(['id', 'workout_session_id', 'name_snapshot as name', 'variant_snapshot as variant']);
        $sets = DB::table('workout_sets')->where('user_id', $athlete)->whereNull('deleted_at')->where('is_completed', true)
            ->whereIn('workout_exercise_id', $rows->pluck('id'))->orderBy('set_number')
            ->get(['id', 'workout_exercise_id', 'set_purpose as purpose', 'actual_reps as reps', 'actual_weight_milli as weight',
                'actual_weight_unit as unit', 'actual_load_type as load', 'actual_load_scope as scope', 'side', 'actual_duration_seconds as seconds',
                'actual_distance as distance', 'actual_distance_unit as distanceUnit'])->groupBy('workout_exercise_id');

        return [
            'page' => $logs->currentPage(), 'more' => $logs->hasMorePages(),
            'items' => $items->map(function ($log) use ($rows, $sets) {
                $log->exercises = $rows->where('workout_session_id', $log->id)->values()->map(fn ($row) => [
                    'id' => $row->id, 'name' => $row->name, 'variant' => $row->variant, 'sets' => $sets->get($row->id, collect()),
                ]);

                return $log;
            }),
        ];
    }
}
