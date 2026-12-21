<?php

namespace App\Http\Controllers;

use App\Actions\WorkoutLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WorkoutController extends Controller
{
    public function start(Request $request, WorkoutLog $service): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user, 403);
        $data = $request->validate(['retrospective' => 'sometimes|boolean', 'slot' => 'nullable|integer|min:1', 'zone' => 'required|timezone', 'operation' => 'required|uuid']);
        $id = $service->start($user, isset($data['slot']) ? (int) $data['slot'] : null, $user->preferences->timezone ?? $data['zone'], $data['operation'], $request->boolean('retrospective'));

        return to_route('workouts.show', $id);
    }

    /** @return list<int> */
    private function comparableTemplates(int $id): array
    {
        // Follow only the published source chain, stopping at a rename, move or missing session.
        $versions = DB::table('session_templates as current_template')
            ->join('routine_versions as current_version', 'current_version.id', '=', 'current_template.routine_version_id')
            ->join('routine_versions as v', 'v.routine_id', '=', 'current_version.routine_id')
            ->join('session_templates as t', 't.routine_version_id', '=', 'v.id')
            ->where('current_template.id', $id)->whereColumn('t.order_index', 'current_template.order_index')
            ->whereColumn('v.version_number', '<=', 'current_version.version_number')
            ->get(['t.id', 't.name', 'v.id as version', 'v.source_version_id'])->keyBy('version');
        $template = $versions->firstWhere('id', $id);
        $ids = [$id];
        while ($template && $template->source_version_id !== null) {
            $parent = $versions->get($template->source_version_id);
            if (! $parent || $parent->name !== $template->name || in_array($parent->id, $ids, true)) {
                break;
            }
            $ids[] = (int) $parent->id;
            $template = $parent;
        }

        return $ids;
    }

    public function show(Request $request, int $workout): Response
    {
        $user = $request->user();
        abort_if(! $user, 403);
        $log = DB::table('workout_sessions')->where('user_id', $user->id)->where('id', $workout)->whereNull('deleted_at')->first();
        abort_if(! $log, 404);
        $rows = DB::table('workout_exercises')->where('workout_session_id', $workout)->whereNull('deleted_at')->orderBy('order_index')->get();
        $sets = DB::table('workout_sets')->whereIn('workout_exercise_id', $rows->pluck('id'))->whereNull('deleted_at')->orderBy('set_number')->get()->groupBy('workout_exercise_id');
        // A planned session only compares with the same template lineage, variant and exercise position.
        $history = DB::table('workout_sets as s')
            ->join('workout_exercises as e', 'e.id', '=', 's.workout_exercise_id')
            ->join('workout_sessions as w', 'w.id', '=', 'e.workout_session_id')
            ->where('w.user_id', $user->id)->when($log->session_template_id,
                fn ($query, $id) => $query->whereIn('w.session_template_id', $this->comparableTemplates($id)),
                fn ($query) => $query->whereNull('w.session_template_id'))
            ->whereIn('w.status', ['completed', 'partial'])->where('w.finished_at', '<=', $log->started_at)->where('w.started_on_local_date', '<=', $log->started_on_local_date)
            ->where('w.id', '<', $workout)->whereIn('e.exercise_id', $rows->pluck('exercise_id'))
            ->whereNull('s.deleted_at')->whereNull('e.deleted_at')->whereNull('w.deleted_at')->where('s.is_completed', true)
            ->orderByDesc('w.started_on_local_date')->orderByDesc('w.finished_at')->orderByDesc('w.id')
            ->select(['s.*', 'w.started_on_local_date as previous_date', 'e.order_index', 'e.exercise_id', 'e.exercise_variant_id', 'e.tracking_mode']);
        $previous = [];
        foreach ($history->cursor() as $entry) {
            $key = implode(':', [$entry->order_index, $entry->exercise_id, $entry->exercise_variant_id, $entry->tracking_mode, $entry->set_number, $entry->set_purpose]);
            $previous[$key] ??= $entry;
        }
        foreach ($rows as $row) {
            $row->sets = $sets->get($row->id, []);
            foreach ($row->sets as $set) {
                $key = implode(':', [$row->order_index, $row->exercise_id, $row->exercise_variant_id, $row->tracking_mode, $set->set_number, $set->set_purpose]);
                $set->previous = $previous[$key] ?? null;
            }
        }
        $catalog = DB::table('exercises')->where('user_id', $user->id)->whereNull('deleted_at')->where('is_archived', false)->orderBy('normalized_name')->get(['id', 'name', 'default_weight_unit']);
        $variants = DB::table('exercise_variants')->where('user_id', $user->id)->whereNull('deleted_at')->get(['id', 'exercise_id', 'name'])->groupBy('exercise_id');
        foreach ($catalog as $item) {
            $item->variants = $variants->get($item->id, []);
        }

        return Inertia::render('Workout', [
            'showSeconds' => $user->preferences->show_seconds ?? true, 'log' => $log, 'rows' => $rows, 'catalog' => $catalog,
            'unit' => $user->preferences->preferred_weight_unit ?? 'kg', 'distanceUnit' => $user->preferences->preferred_distance_unit ?? 'km',
        ]);
    }

    public function change(Request $request, int $workout, WorkoutLog $service): JsonResponse
    {
        $user = $request->user();
        abort_if(! $user, 403);
        if (is_string($request->input('weight'))) {
            $request->merge(['weight' => str_replace(',', '.', $request->input('weight'))]);
        }
        $data = $request->validate([
            'action' => 'required|in:set,remove_set,more,add,replace,notes,pause,resume,completed,partial,discarded',
            'ended_at' => 'sometimes|integer|min:1', 'device' => 'sometimes|uuid', 'owner_user_id' => 'missing', 'user_id' => 'missing', 'version' => 'required|integer|min:1', 'operation' => 'required|uuid',
            'row' => 'required_if:action,more,replace|integer|min:1',
            'exercise' => 'required_if:action,add,replace|integer|min:1', 'variant' => 'nullable|integer|min:1',
            'purpose' => 'sometimes|in:work,warmup', 'reason' => 'nullable|string|max:200',
            'set' => 'required_if:action,set,remove_set|integer|min:1', 'done' => 'required_if:action,set|boolean',
            'weight' => ['nullable', 'regex:/^\d{1,5}(\.\d{1,3})?$/'],
            'unit' => 'required_if:action,set|in:kg,lb', 'reps' => 'nullable|integer|between:1,9999',
            'seconds' => 'nullable|integer|between:1,86400', 'distance' => 'nullable|numeric|decimal:0,3|min:0.001|max:99999',
            'distance_unit' => 'required_if:action,set|in:km,mi', 'load' => 'sometimes|in:external,bodyweight,added,assisted',
            'scope' => 'sometimes|in:total,per_dumbbell', 'side' => 'sometimes|in:both,left,right',
            'failure' => 'sometimes|boolean', 'copied' => 'sometimes|boolean', 'notes' => 'nullable|string|max:1000',
        ], ['weight.regex' => 'Usa un peso positivo con hasta tres decimales.', 'reps.between' => 'Indica al menos una repetición.']);

        return response()->json(['version' => $service->apply($user->id, $workout, $data)]);
    }
}
