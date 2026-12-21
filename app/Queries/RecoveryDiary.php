<?php

namespace App\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

class RecoveryDiary
{
    public function goal(int $owner, string $day): ?float
    {
        $goal = DB::table('recovery_goals')->where('user_id', $owner)->where('effective_on', '<=', $day)
            ->orderByDesc('effective_on')->value('sleep_hundredths');

        return $goal === null ? null : $goal / 100;
    }

    /** @return array{value: float, goal: float|null} */
    public function dashboard(int $owner, string $day): array
    {
        $value = DB::table('recovery_entries')->where('user_id', $owner)->where('day', $day)->value('sleep_hundredths');

        return ['value' => ($value ?? 0) / 100, 'goal' => $this->goal($owner, $day)];
    }

    /** @return array<string, mixed> */
    public function view(int $owner, CarbonImmutable $date, string $today): array
    {
        $day = $date->toDateString();
        $start = $date->subDays(6)->toDateString();
        $owned = DB::table('recovery_entries')->where('user_id', $owner);
        $rows = (clone $owned)->whereBetween('day', [$start, $day])->orderByDesc('day')
            ->get(['id', 'day', 'sleep_hundredths', 'sleep_quality', 'energy', 'fatigue', 'notes', 'revision']);
        $current = $rows->firstWhere('day', $day);
        $week = $rows->map(fn ($row) => $this->day($row));
        $summary = [];
        foreach (['sleepHours', 'sleepQuality', 'energy', 'fatigue'] as $metric) {
            $values = $week->pluck($metric)->filter(fn ($value) => $value !== null);
            $summary[$metric] = [
                'count' => $values->count(),
                'average' => $values->isEmpty() ? null : round($values->avg(), 2),
            ];
        }

        return [
            'entry' => $current ? $this->day($current) + ['notes' => $current->notes, 'revision' => $current->revision] : null,
            'week' => $week, 'start' => $start, 'summary' => $summary,
            'recent' => $owned->where('day', '<=', $today)->orderByDesc('day')->limit(10)->pluck('day'),
        ];
    }

    /** @return array{id: int, day: string, sleepHours: float|null, sleepQuality: int|null, energy: int|null, fatigue: int|null} */
    private function day(stdClass $row): array
    {
        return [
            'id' => $row->id, 'day' => $row->day,
            'sleepHours' => $row->sleep_hundredths === null ? null : $row->sleep_hundredths / 100,
            'sleepQuality' => $row->sleep_quality, 'energy' => $row->energy, 'fatigue' => $row->fatigue,
        ];
    }
}
