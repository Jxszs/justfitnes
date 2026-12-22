<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ExerciseController extends Controller
{
    private const MODES = ['weight_reps', 'reps', 'duration', 'distance_duration', 'weight_duration'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 403);
        $items = DB::table('exercises')->where('user_id', $user->id)->whereNull('deleted_at')->orderBy('normalized_name')->get(['id', 'name', 'type', 'tracking_mode', 'default_weight_unit', 'is_bodyweight', 'is_unilateral', 'notes', 'is_archived']);
        $ids = $items->pluck('id');
        $muscles = DB::table('exercise_muscle_group')->whereIn('exercise_id', $ids)->orderBy('muscle_group_id')->get()->groupBy('exercise_id');
        $anatomy = DB::table('exercise_anatomy')->whereIn('exercise_id', $ids)->get()->groupBy('exercise_id');
        $gear = DB::table('exercise_equipment')->whereIn('exercise_id', $ids)->get()->groupBy('exercise_id');
        $variants = DB::table('exercise_variants')->where('user_id', $user->id)->whereNull('deleted_at')->orderBy('id')->get()->groupBy('exercise_id');
        foreach ($items as $item) {
            $groups = $muscles->get($item->id, collect());
            $item->anatomy = $anatomy->get($item->id, collect())->pluck('anatomy_node_id');
            $item->primary = $groups->firstWhere('role', 'primary')?->muscle_group_id;
            $item->additional_primary = $groups->where('role', 'primary')->pluck('muscle_group_id')->slice(1)->values();
            $item->stabilizers = $groups->where('role', 'stabilizer')->pluck('muscle_group_id');
            $item->secondary = $groups->where('role', 'secondary')->pluck('muscle_group_id');
            $item->equipment = $gear->get($item->id, collect())->pluck('equipment_id');
            $item->variants = $variants->get($item->id, collect())->pluck('name');
            foreach (['is_archived', 'is_bodyweight', 'is_unilateral'] as $flag) {
                $item->$flag = (bool) $item->$flag;
            }
        }

        return Inertia::render('Exercises', [
            'items' => $items,
            'muscles' => DB::table('muscle_groups as g')->leftJoin('anatomy_sections as d', 'd.muscle_group_id', '=', 'g.id')->orderBy('g.name')->get(['g.id', 'g.name', 'g.slug', 'd.keywords', 'd.source']),
            'nodes' => DB::table('anatomy_nodes')->orderBy('id')->get(['id', 'name', 'parent_id', 'muscle_group_id', 'map_zone']),
            'equipment' => DB::table('equipment')->orderBy('name')->get(['id', 'name', 'slug',
            ]), 'unit' => $user->preferences->preferred_weight_unit ?? 'kg']);
    }

    public function archive(Request $request, int $exercise): RedirectResponse
    {
        $request->validate(['is_archived' => 'required|boolean']);
        $changed = DB::table('exercises')->where('user_id', $request->user()?->id)->whereNull('deleted_at')->where('id', $exercise)->update(['is_archived' => $request->boolean('is_archived'), 'updated_at' => now()]);
        abort_unless($changed === 1, 404);

        return back();
    }

    public function save(Request $request, ?int $exercise = null): RedirectResponse
    {
        $owner = $request->user()?->id;
        $owned = DB::table('exercises')->where('user_id', $owner)->whereNull('deleted_at');
        if ($exercise !== null) {
            abort_unless((clone $owned)->where('id', $exercise)->where('is_archived', false)->exists(), 404);
        }
        $mode = is_string($request->input('tracking_mode')) ? $request->input('tracking_mode') : '';
        $weight = str_contains($mode, 'weight');
        $data = $request->validate([
            'name' => 'required|string|max:100', 'type' => 'required|in:strength,cardio,mobility',
            'tracking_mode' => ['required', Rule::in(self::MODES)],
            'default_weight_unit' => [$weight ? 'required' : 'nullable', 'in:kg,lb'],
            'primary' => 'required|integer|exists:muscle_groups,id',
            'anatomy' => ['sometimes', 'array', 'list', 'exists:anatomy_nodes,id'],
            'anatomy.*' => 'integer|distinct',
            'additional_primary' => 'array', 'additional_primary.*' => 'integer|distinct|different:primary|exists:muscle_groups,id',
            'stabilizers' => 'array', 'stabilizers.*' => 'integer|distinct|different:primary|exists:muscle_groups,id',
            'secondary' => 'array', 'secondary.*' => 'integer|distinct|different:primary|exists:muscle_groups,id',
            'equipment' => 'required|array|max:12', 'equipment.*' => 'integer|distinct|exists:equipment,id',
            'is_unilateral' => 'boolean', 'is_bodyweight' => 'boolean', 'notes' => 'nullable|string|max:2000',
            'variants' => 'array|max:20', 'variants.*' => 'required|string|max:100',
        ], [
            'name.required' => 'Escribe el nombre del ejercicio.',
            'primary.required' => 'Selecciona el músculo principal.',
            'equipment.required' => 'Elige al menos un equipo o peso corporal.', 'variants.*.required' => 'Completa o elimina la variante.',
        ]);
        $groups = array_merge([$data['primary']], $data['additional_primary'] ?? [], $data['secondary'] ?? [], $data['stabilizers'] ?? []);
        if (count($groups) !== count(array_unique(array_map('intval', $groups)))) {
            throw ValidationException::withMessages(['primary' => 'Asigna una sola función a cada músculo.']);
        }
        $details = $data['anatomy'] ?? ($exercise === null ? [] : DB::table('exercise_anatomy as a')->join('anatomy_nodes as n', 'a.anatomy_node_id', '=', 'n.id')->where('exercise_id', $exercise)->whereIn('n.muscle_group_id', $groups)->pluck('n.id')->all());
        $nodes = DB::table('anatomy_nodes')->whereIn('id', $details)->get();
        if ($nodes->whereNotIn('muscle_group_id', $groups)->isNotEmpty() || $nodes->pluck('parent_id')->filter()->intersect($details)->isNotEmpty()) {
            throw ValidationException::withMessages(['anatomy' => 'Selecciona músculos de los grupos indicados y evita combinar un músculo entero con sus subdivisiones.']);
        }
        $name = Str::squish($data['name']);
        $key = Str::lower(Str::ascii($name));
        if ($key === '' || strlen($key) > 255) {
            throw ValidationException::withMessages(['name' => 'Escribe un nombre válido.']);
        }
        if ((clone $owned)->when($exercise, fn ($q) => $q->where('id', '!=', $exercise))->where('normalized_name', $key)->exists()) {
            throw ValidationException::withMessages(['name' => 'Ya tienes ese ejercicio. Revisa también los archivados.']);
        }
        $variants = [];
        foreach ($data['variants'] ?? [] as $variant) {
            $normalized = Str::lower(Str::ascii(Str::squish($variant)));
            if (isset($variants[$normalized]) || $normalized === $key || $normalized === '' || strlen($normalized) > 255) {
                throw ValidationException::withMessages(['variants' => 'Usa nombres distintos para el ejercicio y sus variantes.']);
            }
            $variants[$normalized] = Str::squish($variant);
        }
        DB::transaction(function () use ($owned, $owner, $exercise, $name, $key, $mode, $weight, $data, $request, $variants, $details) {
            $now = now();
            $row = [
                'name' => $name,
                'normalized_name' => $key,
                'type' => $data['type'],
                'tracking_mode' => $mode,
                'default_weight_unit' => $weight ? $data['default_weight_unit'] : null,
                'notes' => $data['notes'] ?? null,
                'is_bodyweight' => $request->boolean('is_bodyweight'),
                'is_unilateral' => $request->boolean('is_unilateral'),
                'updated_at' => $now,
            ];
            foreach (['weight', 'reps', 'distance', 'duration'] as $metric) {
                $row['supports_'.$metric] = str_contains($mode, $metric);
            }
            if ($exercise === null) {
                $exercise = DB::table('exercises')->insertGetId($row + ['user_id' => $owner, 'ulid' => (string) Str::ulid(), 'created_at' => $now]);
            } else {
                $owned->where('id', $exercise)->update($row);
                foreach (['exercise_anatomy', 'exercise_muscle_group', 'exercise_equipment'] as $table) {
                    DB::table($table)->where('exercise_id', $exercise)->delete();
                }
            }
            $base = ['exercise_id' => $exercise, 'created_at' => $now, 'updated_at' => $now];
            $roles = array_fill_keys($data['secondary'] ?? [], 'secondary');
            $roles += array_fill_keys($data['stabilizers'] ?? [], 'stabilizer');
            $roles += array_fill_keys($data['additional_primary'] ?? [], 'primary');
            $roles[$data['primary']] = 'primary';
            foreach ($roles as $id => $role) {
                DB::table('exercise_muscle_group')->insert($base + ['muscle_group_id' => $id, 'role' => $role]);
            }
            foreach ($details as $node) {
                DB::table('exercise_anatomy')->insert(['exercise_id' => $exercise, 'anatomy_node_id' => $node]);
            }
            foreach ($data['equipment'] as $id) {
                DB::table('exercise_equipment')->insert($base + ['equipment_id' => $id]);
            }
            // Keep historical variant IDs even after removal and reactivation.
            DB::table('exercise_variants')->where('exercise_id', $exercise)->whereNull('deleted_at')->whereNotIn('normalized_name', array_keys($variants))->update(['deleted_at' => $now, 'updated_at' => $now]);
            foreach ($variants as $normalized => $label) {
                DB::table('exercise_variants')->upsert([$base + [
                    'user_id' => $owner,
                    'ulid' => (string) Str::ulid(),
                    'name' => $label,
                    'normalized_name' => (string) $normalized,
                    'deleted_at' => null,
                ]], ['exercise_id', 'normalized_name'], ['name', 'updated_at', 'deleted_at']);
            }
        });

        return back();
    }
}
