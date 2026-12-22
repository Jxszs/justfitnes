<?php

namespace App\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CoachingRoutine
{
    public function __construct(private PublishRoutine $publisher) {}

    /** @return array<string, mixed> */
    public function snapshot(int $coach, int $version): array
    {
        $source = DB::table('routine_versions as v')->join('routines as r', 'r.id', '=', 'v.routine_id')
            ->where('v.id', $version)->where('v.user_id', $coach)->where('r.user_id', $coach)
            ->where('v.status', 'published')->whereIn('r.status', ['draft', 'active'])
            ->whereNull('v.deleted_at')->whereNull('r.deleted_at')->value('v.snapshot');
        abort_if($source === null, 404);
        $routine = json_decode($source, true, 512, JSON_THROW_ON_ERROR);
        $routine['sessions'] = array_values(array_filter($routine['sessions'], fn ($session) => empty($session['archived']) && $session['rows'] !== []));
        if ($routine['sessions'] === []) {
            throw ValidationException::withMessages(['version' => 'La rutina necesita al menos una sesión con ejercicios.']);
        }

        $rows = collect($routine['sessions'])->pluck('rows')->collapse();
        $exerciseIds = $rows->pluck('exercise')->unique();
        $exercises = DB::table('exercises')->where('user_id', $coach)->whereIn('id', $exerciseIds)
            ->whereNull('deleted_at')->where('is_archived', false)->get()->keyBy('id');
        $groups = DB::table('exercise_muscle_group')->whereIn('exercise_id', $exercises->keys())->get()->groupBy('exercise_id');
        $details = DB::table('exercise_anatomy')->whereIn('exercise_id', $exercises->keys())->get()->groupBy('exercise_id');
        $equipment = DB::table('exercise_equipment')->whereIn('exercise_id', $exercises->keys())->get()->groupBy('exercise_id');
        $variants = DB::table('exercise_variants')->where('user_id', $coach)->whereIn('id', $rows->pluck('variant')->filter())
            ->whereNull('deleted_at')->get()->keyBy('id');

        $catalog = [];
        foreach ($rows as $row) {
            $exercise = $exercises->get($row['exercise']);
            $variant = $variants->get($row['variant'] ?? 0);
            if (! $exercise || (isset($row['variant']) && $variant?->exercise_id !== $exercise->id)) {
                throw ValidationException::withMessages(['version' => 'Actualiza los ejercicios o variantes que dejaron de estar disponibles.']);
            }
            $catalog[$exercise->id] ??= [
                'attributes' => Arr::only((array) $exercise, [
                    'name', 'normalized_name', 'type', 'tracking_mode', 'default_weight_unit', 'supports_weight',
                    'supports_reps', 'supports_duration', 'supports_distance', 'is_unilateral', 'is_bodyweight',
                ]),
                'anatomy' => $details->get($exercise->id, collect())->pluck('anatomy_node_id')->all(),
                'muscles' => $groups->get($exercise->id, collect())->map(fn ($group) => ['muscle_group_id' => $group->muscle_group_id, 'role' => $group->role])->all(),
                'equipment' => $equipment->get($exercise->id, collect())->pluck('equipment_id')->all(),
                'variants' => [],
            ];
            if ($variant) {
                $catalog[$exercise->id]['variants'][$variant->id] = ['name' => $variant->name, 'normalized_name' => $variant->normalized_name];
            }
        }

        return ['routine' => Arr::only($routine, ['name', 'goal', 'split', 'sessions']), 'catalog' => $catalog];
    }

    /** @param array<string, mixed> $payload */
    public function accept(int $athlete, array $payload, string $today): void
    {
        // Called inside the proposal transaction after locking the athlete's account.
        $owner = ['user_id' => $athlete, 'created_at' => now(), 'updated_at' => now()];
        $mapping = [];
        $variants = [];
        foreach ($payload['catalog'] as $source => $entry) {
            $attributes = $entry['attributes'];
            $existing = DB::table('exercises')->where('user_id', $athlete)->where('normalized_name', $attributes['normalized_name'])->first();
            if ($existing && ($existing->deleted_at || $existing->is_archived || $existing->tracking_mode !== $attributes['tracking_mode']
                || (bool) $existing->is_unilateral !== (bool) $attributes['is_unilateral']
                || (bool) $existing->is_bodyweight !== (bool) $attributes['is_bodyweight'])) {
                throw ValidationException::withMessages(['proposal' => 'Hay un ejercicio con el mismo nombre y una configuración incompatible. Revisa tu catálogo o pide al entrenador una variante con otro nombre.']);
            }
            $exercise = $existing->id ?? DB::table('exercises')->insertGetId($attributes + $owner + ['ulid' => (string) Str::ulid()]);
            if (! $existing) {
                $links = ['exercise_id' => $exercise, 'created_at' => now(), 'updated_at' => now()];
                foreach ($entry['muscles'] as $muscle) {
                    DB::table('exercise_muscle_group')->insert($links + $muscle);
                }
                foreach ($entry['anatomy'] ?? [] as $node) {
                    DB::table('exercise_anatomy')->insert(['exercise_id' => $exercise, 'anatomy_node_id' => $node]);
                }
                foreach ($entry['equipment'] as $equipment) {
                    DB::table('exercise_equipment')->insert($links + ['equipment_id' => $equipment]);
                }
            }
            $mapping[$source] = $exercise;
            foreach ($entry['variants'] as $id => $variant) {
                $owned = DB::table('exercise_variants')->where('exercise_id', $exercise)->where('user_id', $athlete)
                    ->where('normalized_name', $variant['normalized_name'])->first();
                if ($owned?->deleted_at) {
                    throw ValidationException::withMessages(['proposal' => 'Restaura la variante correspondiente en tu catálogo antes de aprobar.']);
                }
                $variants[$id] = $owned->id ?? DB::table('exercise_variants')->insertGetId($variant + $owner + [
                    'exercise_id' => $exercise, 'ulid' => (string) Str::ulid(),
                ]);
            }
        }

        $routine = $payload['routine'];
        foreach ($routine['sessions'] as $index => $session) {
            foreach ($session['rows'] as $position => $row) {
                $row['exercise'] = $mapping[$row['exercise']];
                if (isset($row['variant'])) {
                    $row['variant'] = $variants[$row['variant']];
                }
                $routine['sessions'][$index]['rows'][$position] = $row;
            }
        }
        $this->publisher->handle($athlete, null, $routine + ['base' => 0], $today);
    }
}
