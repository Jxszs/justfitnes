<?php

namespace App\Http\Controllers;

use App\Actions\ExtendRoutine;
use App\Actions\PublishRoutine;
use App\Actions\RoutineLifecycle;
use App\Actions\RoutineStarters;
use App\Queries\ExercisePerformance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoutineController extends Controller
{
    public function index(Request $request, RoutineStarters $starters, ExercisePerformance $performance): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);
        $plans = DB::table('routines')->where('user_id', $user->id)->whereNull('deleted_at')
            ->orderByDesc('is_main')->orderByDesc('updated_at')->get(['id', 'status', 'name', 'auto_activate']);
        $versions = DB::table('routine_versions')->where('user_id', $user->id)
            ->orderByDesc('version_number')->get(['id', 'routine_id', 'version_number', 'snapshot', 'published_at']);
        $loads = $performance->routineLoads($user->id);
        $calendar = DB::table('scheduled_sessions as s')->join('session_templates as t', 't.id', '=', 's.session_template_id')
            ->where('s.user_id', $user->id)->where('t.user_id', $user->id)->whereNull('s.deleted_at')
            ->orderBy('s.scheduled_date')->orderBy('s.order_index')
            ->get(['t.routine_version_id', 't.order_index', 's.scheduled_date'])->groupBy('routine_version_id');
        foreach ($versions as $version) {
            $version->calendar = [];
            foreach ($calendar->get($version->id, []) as $slot) {
                $version->calendar[$slot->scheduled_date][] = $slot->order_index - 1;
            }
            $version->snapshot = json_decode($version->snapshot, true, 512, JSON_THROW_ON_ERROR);
            $version->loads = [];
            foreach ($version->snapshot['sessions'] as $i => $session) {
                $root = $loads['roots'][$version->id][$i + 1] ?? null;
                foreach ($session['rows'] as $j => $row) {
                    $key = implode(':', [$root, $j + 1, $row['exercise'], $row['variant'] ?? 0, $row['mode'] ?? '']);
                    if (isset($loads['series'][$key])) {
                        $series = $loads['series'][$key];
                        $series['points'] = array_reverse($series['points']);
                        $version->loads[$i.':'.$j] = $series;
                    }
                }
            }
        }
        $history = $versions->groupBy('routine_id');
        foreach ($plans as $plan) {
            $plan->versions = $history->get($plan->id);
        }
        $catalog = DB::table('exercises')->where('user_id', $user->id)->where('is_archived', false)->whereNull('deleted_at')
            ->orderBy('normalized_name')->get(['id', 'name', 'tracking_mode', 'default_weight_unit', 'normalized_name']);
        $variants = DB::table('exercise_variants')->where('user_id', $user->id)
            ->whereNull('deleted_at')->get(['id', 'name', 'exercise_id'])->groupBy('exercise_id');
        foreach ($catalog as $item) {
            $item->variants = $variants->get($item->id, []);
        }

        $muscles = DB::table('exercise_muscle_group as link')
            ->join('exercises as e', 'e.id', '=', 'link.exercise_id')
            ->join('muscle_groups as m', 'm.id', '=', 'link.muscle_group_id')
            ->where('e.user_id', $user->id)->whereNull('e.deleted_at')
            ->orderBy('m.name')->get(['link.exercise_id', 'link.muscle_group_id', 'link.role', 'm.name', 'm.slug'])->groupBy('exercise_id');

        $details = DB::table('exercise_anatomy as a')
            ->join('anatomy_nodes as n', 'a.anatomy_node_id', '=', 'n.id')
            ->leftJoin('anatomy_nodes as parent', 'parent.id', '=', 'n.parent_id')
            ->whereIn('a.exercise_id', $muscles->keys())
            ->get(['a.exercise_id', 'n.muscle_group_id', 'n.name', 'parent.name as parent'])
            ->groupBy(fn ($n) => $n->exercise_id.':'.$n->muscle_group_id);
        foreach ($muscles as $links) {
            foreach ($links as $link) {
                $link->details = $details->get($link->exercise_id.':'.$link->muscle_group_id, collect())->map(fn ($n) => $n->parent ? $n->parent.' · '.$n->name : $n->name)->values();
            }
        }

        return Inertia::render('Routines', [
            'musclesByExercise' => $muscles,
            'plans' => $plans, 'catalog' => $catalog, 'starters' => $starters->choices(),
            'today' => now($user->preferences->timezone ?? 'UTC')->toDateString(),
            'distanceUnit' => $user->preferences->preferred_distance_unit ?? 'km',

        ]);
    }

    public function save(Request $request, PublishRoutine $publish, ?int $routine = null): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'goal' => 'nullable|string|max:200',
            'split' => 'required|string|max:80',
            'starts_on' => 'nullable|date_format:Y-m-d',
            'ends_on' => 'nullable|date_format:Y-m-d',
            'auto_activate' => 'sometimes|boolean',
            'base' => 'required|integer|min:0',
            'source' => 'nullable|integer|min:1',
            'sessions' => 'required|array|list|max:20',
            'sessions.*' => 'array:name,notes,minutes,rows,archived',
            'sessions.*.archived' => 'boolean',
            'sessions.*.name' => 'required|string|max:80',
            'sessions.*.notes' => 'nullable|string|max:1000',
            'sessions.*.minutes' => 'nullable|integer|min:1|max:1440',
            'sessions.*.rows' => 'present|array|list|max:40',
            'sessions.*.rows.*' => 'array:exercise,variant,sets,min,max,weight,unit,seconds,distance,distance_unit,rest,notes,optional',
            'sessions.*.rows.*.exercise' => 'required|integer',
            'sessions.*.rows.*.variant' => 'nullable|integer',
            'sessions.*.rows.*.sets' => 'required|integer|min:1|max:30',
            'sessions.*.rows.*.min' => 'nullable|integer|min:1|max:9999',
            'sessions.*.rows.*.max' => 'nullable|integer|min:1|max:9999|gte:sessions.*.rows.*.min',
            'sessions.*.rows.*.weight' => 'nullable|numeric|decimal:0,3|min:0|max:99999',
            'sessions.*.rows.*.unit' => 'required|in:kg,lb',
            'sessions.*.rows.*.seconds' => 'nullable|integer|min:1|max:86400',
            'sessions.*.rows.*.distance' => 'nullable|numeric|decimal:0,3|min:0.001|max:99999',
            'sessions.*.rows.*.distance_unit' => 'required|in:km,mi',
            'sessions.*.rows.*.rest' => 'nullable|integer|min:0|max:86400',
            'sessions.*.rows.*.notes' => 'nullable|string|max:500',
            'sessions.*.rows.*.optional' => 'boolean',
        ], [
            'sessions.*.rows.*.max.gte' => 'El máximo de repeticiones debe ser igual o superior al mínimo.',
            'sessions.*.rows.*.exercise.required' => 'Selecciona un ejercicio del catálogo.',
            'sessions.*.name.required' => 'Escribe el nombre de cada sesión.',
        ]);
        if (! empty($data['starts_on']) && ! empty($data['ends_on']) && $data['ends_on'] < $data['starts_on']) {
            throw ValidationException::withMessages(['ends_on' => 'La fecha final es anterior al inicio.']);
        }
        $publish->handle($user->id, $routine, $data, now($user->preferences->timezone ?? 'UTC')->toDateString());

        return back();
    }

    public function importStarter(Request $request, RoutineStarters $starters): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        $data = $request->validate(['division' => 'required|string|max:80']);
        $starters->import($user, $data['division']);

        return back();
    }

    public function transition(Request $request, int $routine, RoutineLifecycle $lifecycle, ExtendRoutine $extend): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        $data = $request->validate([
            'action' => 'required|in:activate,archive,restore,extend',
            'ends_on' => 'required_if:action,extend|date_format:Y-m-d',
            'base' => 'required_if:action,extend|integer|min:1',
        ]);
        if ($data['action'] === 'extend') {
            $extend->handle($user, $routine, $data['ends_on'], (int) $data['base']);
        } else {
            $lifecycle->transition($user, $routine, $data['action']);
        }

        return back();
    }
}
