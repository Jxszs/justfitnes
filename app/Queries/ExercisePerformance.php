<?php

namespace App\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** @phpstan-import-type Effort from ExerciseStagnation */
class ExercisePerformance
{
    public function __construct(private SessionLineage $lineage, private ExerciseStagnation $stagnation) {}

    private function confirmed(int $owner): Builder
    {
        return DB::table('workout_sets as s')->join('workout_exercises as e', 'e.id', '=', 's.workout_exercise_id')
            ->join('workout_sessions as w', 'w.id', '=', 'e.workout_session_id')
            ->where('w.user_id', $owner)->where('e.user_id', $owner)->where('s.user_id', $owner)
            ->whereIn('w.status', ['completed', 'partial'])->where('s.is_completed', true)->where('s.set_purpose', 'work')
            ->whereNull('w.deleted_at')->whereNull('e.deleted_at')->whereNull('s.deleted_at');
    }

    /** @return array{roots:array<int,array<int,int>>,series:array<string,array{kind:string,points:list<array{date:string,kg:float}>}>} */
    public function routineLoads(int $owner): array
    {
        $templates = $this->lineage->templates($owner);
        $chains = $this->lineage->chains($templates);
        $columns = ['w.session_template_id', 'w.id', 'w.started_on_local_date', 'e.order_index', 'e.exercise_id', 'e.exercise_variant_id', 'e.tracking_mode', 's.actual_load_type', 's.actual_load_scope', 's.side'];
        $rows = $this->confirmed($owner)->whereNotNull('w.session_template_id')
            ->whereIn('s.actual_load_type', ['external', 'added'])->whereNotNull('s.actual_weight_milli')
            ->select($columns)->selectRaw("MAX(s.actual_weight_milli * CASE WHEN s.actual_weight_unit = 'lb' THEN 0.45359237 ELSE 1 END) as peak")
            ->groupBy(...$columns)->orderByDesc('w.started_on_local_date')->orderByDesc('w.id')->orderBy('s.actual_load_type')->orderBy('s.actual_load_scope')->orderBy('s.side');
        $series = [];
        foreach ($rows->cursor() as $row) {
            $chain = $chains[$row->session_template_id] ?? [];
            if (! $chain) {
                continue;
            }
            $key = implode(':', [end($chain), $row->order_index, $row->exercise_id, $row->exercise_variant_id ?? 0, $row->tracking_mode]);
            $kind = implode(':', [$row->actual_load_type, $row->actual_load_scope, $row->side]);
            // Compare the same load and side as the latest recorded effort.
            $series[$key] ??= ['kind' => $kind, 'points' => []];
            if ($series[$key]['kind'] === $kind && count($series[$key]['points']) < 6) {
                $series[$key]['points'][] = ['date' => $row->started_on_local_date, 'kg' => round($row->peak / 1000, 3)];
            }
        }
        $loads = [];
        foreach ($templates as $template) {
            $chain = $chains[$template->id] ?? [];
            if (! $chain) {
                continue;
            }
            $loads[$template->version][$template->order_index] = $chain[array_key_last($chain)];
        }

        return ['roots' => $loads, 'series' => $series];
    }

    /** @return list<array{id: string, name: string}> */
    public function choices(int $owner): array
    {
        return array_values($this->confirmed($owner)
            ->join('exercises as exercise', 'exercise.id', '=', 'e.exercise_id')
            ->leftJoin('exercise_variants as variant', 'variant.id', '=', 'e.exercise_variant_id')
            ->select('e.exercise_id', 'e.exercise_variant_id', 'exercise.name', 'variant.name as variant')
            ->distinct()->orderBy('exercise.name')->orderBy('variant.name')->orderBy('e.exercise_id')->orderBy('e.exercise_variant_id')->get()
            ->map(fn ($row) => [
                'id' => $row->exercise_id.':'.($row->exercise_variant_id ?? 0),
                'name' => $row->name.($row->variant ? ' · '.$row->variant : ''),
            ])->all());
    }

    /** @return array{id: string, name: string}|null */
    public function ownedChoice(int $owner, string $selection): ?array
    {
        [$exerciseId, $variantId] = array_map('intval', explode(':', $selection));
        $exercise = DB::table('exercises')->where('user_id', $owner)->where('id', $exerciseId)->whereNull('deleted_at')->value('name');
        if ($exercise === null) {
            return null;
        }
        $variant = $variantId ? DB::table('exercise_variants')->where('user_id', $owner)
            ->where('exercise_id', $exerciseId)->where('id', $variantId)->whereNull('deleted_at')->value('name') : null;
        if ($variantId && $variant === null) {
            return null;
        }

        return ['id' => $selection, 'name' => $exercise.($variant === null ? '' : ' · '.$variant)];
    }

    /** @return list<array<string, mixed>> */
    public function groups(int $owner, string $selection, CarbonImmutable $today): array
    {
        [$exercise, $variant] = array_map('intval', explode(':', $selection));
        $templates = $this->lineage->templates($owner);
        $chains = $this->lineage->chains($templates);
        $rows = $this->confirmed($owner)->where('e.exercise_id', $exercise)
            ->when($variant, fn ($query) => $query->where('e.exercise_variant_id', $variant), fn ($query) => $query->whereNull('e.exercise_variant_id'))
            ->orderByDesc('w.started_on_local_date')->orderByDesc('w.id')->orderBy('s.id')
            ->select(['w.id as workout', 'w.name', 'w.started_on_local_date as date', 'w.session_template_id', 'e.order_index', 'e.tracking_mode',
                's.actual_weight_milli', 's.actual_weight_unit', 's.actual_load_type', 's.actual_load_scope', 's.side', 's.actual_reps']);
        $groups = [];
        $efforts = [];
        $end = $today->toDateString();
        foreach ($rows->cursor() as $row) {
            $template = $templates->get($row->session_template_id);
            $root = $chains[$row->session_template_id] ?? [$row->session_template_id ?? 0];
            $position = $row->session_template_id ? $row->order_index : 0;
            $key = implode(':', [end($root), $position, $row->tracking_mode, $row->actual_load_type, $row->actual_load_scope, $row->side]);
            $load = in_array($row->actual_load_type, ['external', 'added', 'assisted'], true);
            $kg = $load && $row->actual_weight_milli !== null
                ? $row->actual_weight_milli / 1000 * ($row->actual_weight_unit === 'lb' ? 0.45359237 : 1)
                : null;
            $reps = $row->actual_reps !== null ? (int) $row->actual_reps : null;
            $volume = in_array($row->actual_load_type, ['external', 'added'], true) && $kg !== null && $reps !== null ? $kg * $reps : null;
            $groups[$key] ??= [
                'id' => $key, 'name' => $template ? $template->routine.' · '.$template->name : ($row->session_template_id ? $row->name : 'Sesiones libres'),
                'position' => $position, 'mode' => $row->tracking_mode,
                'load' => $row->actual_load_type, 'scope' => $row->actual_load_scope, 'side' => $row->side,
                'records' => [], 'sessions' => [],
            ];

            if (in_array($row->actual_load_type, ['external', 'added'], true)) {
                $this->record($groups[$key]['records'], 'load', $kg, $row, $kg === null ? null : $row->actual_weight_milli / 1000, $row->actual_weight_unit);
            }
            $this->record($groups[$key]['records'], 'reps', $reps, $row);

            if ($reps !== null && $reps > 0 && $row->date <= $end
                && $this->stagnation->supports($row->tracking_mode, $row->actual_load_type)
                && ($row->actual_load_type === 'bodyweight' || $kg !== null)) {
                $efforts[$key] = $this->rememberEffort($efforts[$key] ?? [], [
                    'date' => $row->date, 'workout' => (int) $row->workout,
                    'kg' => $kg === null ? null : round($kg, 3), 'reps' => $reps,
                ]);
            }

            // Records cover all history. The chart keeps the latest twelve distinct workouts.
            $workout = (int) $row->workout;
            $sessions = $groups[$key]['sessions'];
            if (isset($sessions[$workout]) || count($sessions) < 12) {
                $groups[$key]['sessions'][$workout] = $this->addSet(
                    $sessions[$workout] ?? ['workout' => $workout, 'date' => $row->date, 'load' => null, 'reps' => null, 'volume' => null, 'sets' => 0],
                    $kg, $reps, $volume,
                );
            }
        }

        return array_map(function (array $group) use ($efforts, $today): array {
            $group['stagnation'] = $this->stagnation->assess(
                $efforts[$group['id']] ?? [], $today, $this->stagnation->supports($group['mode'], $group['load']),
            );
            $group['sessions'] = array_map(function (array $session): array {
                foreach (['load', 'volume'] as $metric) {
                    if ($session[$metric] !== null) {
                        $session[$metric] = round($session[$metric], 3);
                    }
                }

                return $session;
            }, array_reverse(array_values($group['sessions'])));

            return $group;
        }, array_values($groups));
    }

    /**
     * @param  array<string, Effort>  $efforts
     * @param  Effort  $current
     * @return array<string, Effort>
     */
    private function rememberEffort(array $efforts, array $current): array
    {
        $date = $current['date'];
        $prior = $efforts[$date] ?? null;
        if ($prior === null && count($efforts) >= ExerciseStagnation::SAMPLE_DAYS) {
            return $efforts;
        }
        // Rows arrive newest first. Each date contributes its highest-load set and its actual repetitions.
        if ($prior === null || [$current['kg'], $current['reps']] > [$prior['kg'], $prior['reps']]) {
            $efforts[$date] = $current;
        }

        return $efforts;
    }

    /**
     * @param  array{workout: int, date: string, load: ?float, reps: ?int, volume: ?float, sets: int}  $session
     * @return array{workout: int, date: string, load: ?float, reps: ?int, volume: ?float, sets: int}
     */
    private function addSet(array $session, ?float $kg, ?int $reps, ?float $volume): array
    {
        $session['sets']++;
        if ($kg !== null) {
            $session['load'] = max($session['load'] ?? $kg, $kg);
        }
        if ($reps !== null) {
            $session['reps'] = max($session['reps'] ?? $reps, $reps);
        }
        if ($volume !== null) {
            $session['volume'] = ($session['volume'] ?? 0) + $volume;
        }

        return $session;
    }

    /** @param array<string, array<string, mixed>> $records */
    private function record(array &$records, string $type, int|float|null $score, \stdClass $row, ?float $display = null, ?string $unit = null): void
    {
        if ($score === null || (isset($records[$type]) && $records[$type]['score'] >= $score)) {
            return;
        }

        $records[$type] = ['score' => $score, 'value' => $display ?? $score, 'unit' => $unit, 'date' => $row->date, 'workout' => $row->workout];
    }
}
