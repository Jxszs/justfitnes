<?php

namespace App\Http\Controllers;

use App\Actions\CorrectWorkout;
use App\Queries\ExercisePerformance;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class HistoryController extends Controller
{
    public function index(Request $request, CorrectWorkout $service): Response
    {
        $owner = $request->user()?->id;
        abort_if(! $owner, 403);
        $data = $request->validate(['workout' => 'sometimes|integer', 'manual' => 'sometimes|integer', 'revision' => 'sometimes|integer']);
        $logs = DB::table('workout_sessions')->where('user_id', $owner)->whereIn('status', ['completed', 'partial'])->orderByDesc('started_on_local_date')->orderByDesc('id');
        $manual = DB::table('attendance_records as a')->join('scheduled_sessions as s', 's.id', '=', 'a.scheduled_session_id')
            ->where('a.user_id', $owner)->whereNull('a.workout_session_id')->whereNull('a.deleted_at')->whereNull('s.deleted_at')
            ->orderByDesc('a.recorded_for_date')->get(['a.id', 'a.version', 'a.attendance_status', 'a.declared_completion', 'a.recorded_for_date', 's.snapshot']);
        foreach ($manual as $m) {
            $m->name = json_decode($m->snapshot, true, 512, JSON_THROW_ON_ERROR)['name'];
            unset($m->snapshot);
        }
        $detail = null;
        $catalog = [];
        $revisions = [];
        $compare = null;
        $chosen = null;
        if (isset($data['workout']) || isset($data['manual'])) {
            $session = isset($data['workout']);
            $id = (int) ($data['workout'] ?? $data['manual']);
            if ($session) {
                $log = (clone $logs)->where('id', $id)->first();
                abort_if(! $log, 404);
                $detail = $service->snapshot($log);
                $catalog = DB::table('exercises')->where('user_id', $owner)->whereNull('deleted_at')->where('is_archived', false)->orderBy('normalized_name')->get(['id', 'name', 'tracking_mode']);
                $variants = DB::table('exercise_variants')->where('user_id', $owner)->whereNull('deleted_at')->get(['id', 'exercise_id', 'name'])->groupBy('exercise_id');
                foreach ($catalog as $item) {
                    $item->variants = $variants->get($item->id, []);
                }
            } else {
                $chosen = $manual->firstWhere('id', $id);
                abort_if(! $chosen, 404);
            }
            $query = DB::table('workout_revisions')->where('user_id', $owner)->where('entity_type', $session ? 'workout_session' : 'attendance_record')->where('entity_id', $id);
            $revisions = (clone $query)->orderByDesc('id')->get(['id', 'action', 'reason', 'occurred_at']);
            if (isset($data['revision'])) {
                $revision = $query->where('id', $data['revision'])->first();
                abort_if(! $revision, 404);
                $compare = ['before' => json_decode($revision->before_json, true, 512, JSON_THROW_ON_ERROR), 'after' => json_decode($revision->after_json, true, 512, JSON_THROW_ON_ERROR)];
            }
        }
        $items = $logs->get(['id', 'name', 'status', 'started_on_local_date', 'deleted_at', 'purge_after_at', 'version']);
        $names = DB::table('workout_exercises')->where('user_id', $owner)->whereNull('deleted_at')->get(['workout_session_id', 'name_snapshot', 'variant_snapshot'])->groupBy('workout_session_id');
        foreach ($items as $item) {
            $item->exercises = $names->get($item->id, collect())->map(fn ($e) => trim($e->name_snapshot.' '.$e->variant_snapshot));
        }

        return Inertia::render('History', [
            'logs' => $items, 'manuals' => $manual, 'detail' => $detail, 'chosen' => $chosen, 'catalog' => $catalog,
            'revisions' => $revisions, 'compare' => $compare, 'stats' => $this->stats($owner),
        ]);
    }

    public function progress(Request $request): Response
    {
        $owner = $request->user()?->id;
        abort_if(! $owner, 403);

        return Inertia::render('Progress', ['stats' => $this->stats($owner, true)]);
    }

    public function exercisePerformance(Request $request, ExercisePerformance $performance): Response
    {
        $owner = $request->user()?->id;
        abort_if(! $owner, 403);
        $input = $request->validate(['series' => ['sometimes', 'required', 'string', 'regex:/^[1-9]\d{0,18}:(0|[1-9]\d{0,18})$/']]);
        $choices = $performance->choices($owner);
        $selection = $input['series'] ?? $choices[0]['id'] ?? null;
        if ($selection !== null && ! in_array($selection, array_column($choices, 'id'), true)) {
            $choice = $performance->ownedChoice($owner, $selection);
            abort_if($choice === null, 404);
            array_unshift($choices, $choice);
        }

        $today = CarbonImmutable::today($request->user()->preferences->timezone ?? 'UTC');

        return Inertia::render('ExercisePerformance', [
            'choices' => $choices, 'selection' => $selection,
            'groups' => $selection === null ? [] : $performance->groups($owner, $selection, $today),
        ]);
    }

    /** @return array<string,mixed> */
    private function stats(int $owner, bool $withMonths = false): array
    {
        $sets = DB::table('workout_sets as s')->join('workout_exercises as e', 'e.id', '=', 's.workout_exercise_id')
            ->join('workout_sessions as w', 'w.id', '=', 'e.workout_session_id')->where('w.user_id', $owner)
            ->whereIn('w.status', ['completed', 'partial'])->whereNull('w.deleted_at')->whereNull('e.deleted_at')->whereNull('s.deleted_at')
            ->where('s.is_completed', true)->where('s.set_purpose', 'work')
            ->select(['s.actual_weight_milli', 's.actual_weight_unit', 's.actual_load_scope', 's.actual_load_type', 's.side', 's.actual_reps', 'e.exercise_id', 'e.name_snapshot', 'e.exercise_variant_id', 'e.variant_snapshot', 'w.started_on_local_date', 'w.id as workout']);
        $best = [];
        $monthly = [];
        $volume = 0;
        $count = 0;
        foreach ($sets->orderByDesc('w.started_on_local_date')->orderByDesc('w.id')->orderBy('s.id')->cursor() as $s) {
            $count++;
            $month = substr($s->started_on_local_date, 0, 7);
            if ($withMonths) {
                $monthly[$month]['sets'] = ($monthly[$month]['sets'] ?? 0) + 1;
            }
            if (! $s->actual_weight_milli || ! in_array($s->actual_load_type, ['external', 'added'], true)) {
                continue;
            }
            $kg = $s->actual_weight_milli / 1000 * ($s->actual_weight_unit === 'lb' ? 0.45359237 : 1);
            $work = $kg * ($s->actual_reps ?? 0);
            $volume += $work;
            if ($withMonths) {
                $monthly[$month]['volume'] = ($monthly[$month]['volume'] ?? 0) + $work;
            }
            $key = implode(':', [$s->exercise_id, $s->exercise_variant_id, $s->actual_load_type, $s->actual_load_scope, $s->side]);
            if (! isset($best[$key]) || $kg > $best[$key]['kg']) {
                $best[$key] = ['name' => trim($s->name_snapshot.' '.$s->variant_snapshot), 'kg' => $kg, 'unit' => $s->actual_weight_unit, 'weight' => $s->actual_weight_milli / 1000,
                    'scope' => $s->actual_load_scope, 'load' => $s->actual_load_type, 'side' => $s->side, 'date' => $s->started_on_local_date, 'workout' => $s->workout];
            }
        }
        $dates = DB::table('attendance_records')->where('user_id', $owner)->whereNull('deleted_at')->whereIn('attendance_status', ['present', 'present_no_detail'])->distinct()->orderBy('recorded_for_date')->pluck('recorded_for_date');
        $last = null;
        $streak = 0;
        $longest = 0;
        foreach ($dates as $date) {
            if ($withMonths) {
                $month = substr($date, 0, 7);
                $monthly[$month]['days'] = ($monthly[$month]['days'] ?? 0) + 1;
            }
            $streak = $last === $date ? $streak + 1 : 1;
            $longest = max($longest, $streak);
            $last = CarbonImmutable::parse($date)->addDay()->toDateString();
        }

        $stats = ['volume' => round($volume, 3), 'records' => array_values($best), 'count' => $count, 'streak' => $longest];
        if ($withMonths) {
            foreach ($monthly as $key => $totals) {
                $monthly[$key]['volume'] = round($totals['volume'] ?? 0, 3);
            }
            $stats['monthly'] = $monthly;
        }

        return $stats;
    }

    public function change(Request $request, int $entry, CorrectWorkout $service): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user, 403);
        $data = $request->validate([
            'action' => 'required|in:info,attendance,add,exercise,more,set,remove_set,remove_exercise,trash,restore,purge',
            'version' => 'required|integer|min:1', 'operation' => 'required|uuid', 'reason' => 'nullable|string|max:250',
            'confirm' => 'required_if:action,purge|accepted_if:action,purge', 'as_free' => 'sometimes|boolean',
            'name' => 'required_if:action,info|string|max:100', 'date' => 'required_if:action,info|date_format:Y-m-d',
            'zone' => 'sometimes|timezone', 'status' => 'required_if:action,info|in:partial,completed',
            'attendance' => 'required_if:action,attendance|in:absent,present,partial,completed',
            'row' => 'required_if:action,exercise,remove_exercise,remove_set,more|integer|min:1',
            'exercise' => 'required_if:action,add,exercise|integer|min:1', 'variant' => 'nullable|integer|min:1',
            'set' => 'required_if:action,set,remove_set|integer|min:1', 'purpose' => 'required_if:action,set|in:work,warmup',
            'done' => 'required_if:action,set|boolean', 'weight' => ['nullable', 'regex:/^\d{1,5}(\.\d{1,3})?$/'],
            'unit' => 'required_if:action,set|in:kg,lb', 'reps' => 'nullable|integer|between:1,9999',
            'seconds' => 'nullable|integer|between:1,86400', 'distance' => 'nullable|numeric|decimal:0,3|min:0.001|max:99999',
            'distance_unit' => 'required_if:action,set|in:km,mi', 'load' => 'sometimes|in:external,bodyweight,added,assisted',
            'scope' => 'sometimes|in:total,per_dumbbell', 'side' => 'sometimes|in:both,left,right',
            'failure' => 'sometimes|boolean', 'copied' => 'sometimes|boolean', 'notes' => 'nullable|string|max:1000',
        ]);
        $zone = $user->preferences->timezone ?? $data['zone'] ?? 'UTC';
        $service->apply($user->id, $entry, $data, CarbonImmutable::today($zone)->toDateString());
        if (in_array($data['action'], ['purge', 'trash'], true)) {
            return to_route('history');
        }

        return to_route('history', [($data['action'] === 'attendance' ? 'manual' : 'workout') => $entry]);
    }
}
