<?php

namespace App\Http\Controllers;

use App\Actions\RescheduleSession;
use App\Actions\ScheduleWeek;
use App\Queries\NutritionDiary;
use App\Queries\RecoveryDiary;
use App\Queries\TrainingSummary;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WeekController extends Controller
{
    public function dashboard(Request $request, TrainingSummary $summary, NutritionDiary $nutrition, RecoveryDiary $recovery): Response
    {
        $user = $request->user();
        abort_if(! $user, 403);
        $input = $request->validate(['zone' => 'nullable|timezone']);
        $today = CarbonImmutable::today($user->preferences->timezone ?? $input['zone'] ?? 'UTC');
        $first = $today->subDays(($today->dayOfWeekIso - ($user->preferences->week_starts_on ?? 1) + 7) % 7);
        $start = $today->subDays(8)->toDateString();
        $end = $today->addDays(8)->toDateString();

        $ranges = DB::table('weekly_plans')->where('user_id', $user->id)->whereNull('deleted_at')
            ->where('week_start_date', '<=', $end)->where('week_end_date', '>=', $start)->get(['week_start_date', 'week_end_date', 'week_kind']);
        $date = $today->toDateString();
        $current = $ranges->first(fn ($range) => $range->week_start_date <= $date && $range->week_end_date >= $date);
        if ($current) {
            $first = CarbonImmutable::parse($current->week_start_date, 'UTC');
        }

        return Inertia::render('Dashboard', [
            'sleepToday' => $recovery->dashboard($user->id, $date),
            'nutritionToday' => $nutrition->dashboard($user->id, $date),
            'summary' => $summary->week($user->id, [$first->toDateString(), $first->addDays(6)->toDateString()]),
            'unconfirmed' => DB::table('scheduled_sessions')->where('user_id', $user->id)->whereNull('deleted_at')->whereIn('planning_status', ['planned', 'rescheduled'])->where('scheduled_date', '<', $today->addDay()->toDateString())->orderByDesc('scheduled_date')->get(['id', 'scheduled_date']),
            'openLogs' => DB::table('workout_sessions')->where('user_id', $user->id)->whereNull('deleted_at')->whereIn('status', ['in_progress', 'paused'])->orderByDesc('id')->get(['id', 'name', 'status', 'started_on_local_date']),
            'recentLogs' => DB::table('workout_sessions')->where('user_id', $user->id)->whereNull('deleted_at')->whereIn('status', ['completed', 'partial'])->orderByDesc('started_on_local_date')->orderByDesc('finished_at')->orderByDesc('id')->limit(3)->get(['id', 'name', 'status', 'started_on_local_date']),
            'agenda' => DB::table('scheduled_sessions as s')->leftJoin('session_templates as t', 's.session_template_id', '=', 't.id')
                ->where('s.user_id', $user->id)->whereNull('s.deleted_at')->whereBetween('s.scheduled_date', [$start, $end])
                ->orderBy('s.scheduled_date')->orderBy('s.order_index')->get(['s.id', 's.planning_status', 's.scheduled_date', 's.scheduled_time', DB::raw("coalesce(t.name, 'Entrenamiento libre') as name")]),
            'ranges' => $ranges,
        ]);
    }

    public function index(Request $request, ScheduleWeek $scheduler, TrainingSummary $summary): Response
    {
        $user = $request->user();
        abort_if(! $user, 403);
        $input = $request->validate(['date' => 'nullable|date_format:Y-m-d', 'zone' => 'nullable|timezone']);
        $zone = $user->preferences->timezone ?? $input['zone'] ?? 'UTC';
        $today = CarbonImmutable::today($zone)->toDateString();
        $date = CarbonImmutable::parse($input['date'] ?? $today, 'UTC');
        $start = $date->subDays(($date->dayOfWeekIso - ($user->preferences->week_starts_on ?? 1) + 7) % 7);
        $week = DB::table('weekly_plans as w')->join('training_periods as p', 'p.id', '=', 'w.training_period_id')
            ->where('w.user_id', $user->id)->whereNull('w.deleted_at')->where('w.week_start_date', '<=', $date->toDateString())
            ->where('w.week_end_date', '>=', $date->toDateString())->first(['w.id', 'w.revision', 'w.week_start_date', 'w.week_kind', 'w.is_locked', 'w.training_period_id', 'p.name', 'p.ends_on', 'p.training_days', 'p.planning_mode', 'p.distribution', 'p.routine_id']);
        if ($week) {
            $start = CarbonImmutable::parse($week->week_start_date, 'UTC');
            $version = DB::table('training_periods as p')->join('routine_versions as v', 'p.routine_version_id', '=', 'v.id')
                ->where('p.id', $week->training_period_id)->value('v.snapshot');
            $week->goal = $version ? (json_decode($version, true, 512, JSON_THROW_ON_ERROR)['goal'] ?? null) : null;
            $week->period_revision = DB::table('weekly_plans')->where('training_period_id', $week->training_period_id)->sum('revision');
        }
        $slots = $week ? DB::table('scheduled_sessions')->where('weekly_plan_id', $week->id)->where('user_id', $user->id)->whereNull('deleted_at')
            ->orderBy('scheduled_date')->orderBy('order_index')->get(['id', 'original_scheduled_date', 'session_kind', 'completed_at', 'scheduled_date', 'scheduled_time', 'session_template_id', 'snapshot', 'planning_status']) : collect([]);
        foreach ($slots as $slot) {
            $slot->snapshot = json_decode($slot->snapshot, true, 512, JSON_THROW_ON_ERROR);
        }

        $next = DB::table('weekly_plans')->where('user_id', $user->id)->whereNull('deleted_at')->where('is_locked', false)->where('week_start_date', $start->addWeek()->toDateString())->first();
        $future = $week && $next ? DB::table('scheduled_sessions as s')->join('session_templates as t', 's.session_template_id', '=', 't.id')
            ->where('s.weekly_plan_id', $next->id)->where('s.user_id', $user->id)->whereNull('s.deleted_at')->whereNull('s.completed_at')
            ->whereIn('s.planning_status', ['planned', 'rescheduled'])->where('s.is_extraordinary', false)
            ->orderBy('s.scheduled_date')->orderBy('s.order_index')->get(['s.id', 's.scheduled_date', 's.scheduled_time', 't.name']) : [];
        $range = [$start->toDateString(), $start->addDays(6)->toDateString()];
        $events = DB::table('reschedule_events')->where('user_id', $user->id)
            ->where(fn ($query) => $query->whereBetween('before_date', $range)->orWhereBetween('after_date', $range))
            ->orderByDesc('id')->get(['id', 'before_date', 'after_date', 'event_type', 'metadata_json']);
        foreach ($events as $event) {
            $event->details = json_decode($event->metadata_json, true, 512, JSON_THROW_ON_ERROR);
            unset($event->metadata_json);
        }
        $month = [$date->startOfMonth()->toDateString(), $date->endOfMonth()->toDateString()];
        $markers = DB::table('scheduled_sessions as s')->join('weekly_plans as w', 'w.id', '=', 's.weekly_plan_id')
            ->leftJoin('attendance_records as a', function ($join) {
                $join->on('a.scheduled_session_id', '=', 's.id')->whereNull('a.deleted_at');
            })->where('s.user_id', $user->id)->whereNull('s.deleted_at')->whereNull('w.deleted_at')
            ->whereBetween(DB::raw('COALESCE(a.recorded_for_date, s.scheduled_date)'), $month)
            ->get([DB::raw('COALESCE(a.recorded_for_date, s.scheduled_date) as scheduled_date'), 's.session_kind', 'w.week_kind', 's.planning_status', 'a.attendance_status']);

        $records = DB::table('attendance_records as a')
            ->leftJoin('attendance_recoveries as r', function ($join) {
                $join->on('r.original_attendance_record_id', '=', 'a.id')->whereIn('r.status', ['planned', 'completed']);
            })
            ->where('a.user_id', $user->id)->whereIn('a.scheduled_session_id', $slots->pluck('id'))
            ->get(['a.scheduled_session_id', 'a.attendance_status', 'a.workout_session_id', 'a.declared_completion', 'a.has_detail', 'r.status as recovery_status', 'r.recovered_on_date', 'r.recovery_workout_session_id'])->keyBy('scheduled_session_id');
        foreach ($slots as $slot) {
            $slot->attendance = $records->get($slot->id);
        }
        $free = DB::table('attendance_records as a')->join('workout_sessions as l', 'l.id', '=', 'a.workout_session_id')
            ->leftJoin('attendance_recoveries as r', 'r.recovery_attendance_record_id', '=', 'a.id')
            ->where('a.user_id', $user->id)->whereNull('a.scheduled_session_id')->whereNull('a.deleted_at')->whereNull('l.deleted_at')
            ->orderByDesc('a.recorded_for_date')->get(['a.id', 'a.workout_session_id', 'a.recorded_for_date', 'l.name', 'l.status', 'r.id as recovery']);
        $metrics = $summary->plan($user->id, $range);

        return Inertia::render('Calendar', [
            'activity' => $summary->year($user->id, $date), 'metrics' => $metrics, 'freeLogs' => $free,
            'future' => $future, 'nextRevision' => $next?->revision, 'events' => $events, 'markers' => $markers, 'focus' => $date->toDateString(),
            'today' => $today, 'zone' => $zone, 'start' => $start->toDateString(), 'week' => $week, 'slots' => $slots,
            'options' => $scheduler->templates($user->id)->values(),
            'saved' => DB::table('weekly_plans')->where('user_id', $user->id)->whereNull('deleted_at')->orderByDesc('week_start_date')->pluck('week_start_date'),
        ]);
    }

    public function reschedule(Request $request, RescheduleSession $action): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user, 403);
        $data = $request->validate([
            'week' => 'required|integer', 'revision' => 'required|integer|min:1',
            'next_revision' => 'nullable|integer|min:1', 'zone' => 'required|timezone',
            'date' => 'required|date_format:Y-m-d', 'retrospective' => 'sometimes|boolean', 'action' => 'required|in:move,advance,extra,free,saved',
            'source' => 'nullable|required_if:action,move,advance,extra|integer|min:1',
            'target' => 'nullable|integer|min:1', 'template' => 'nullable|required_if:action,saved|integer|min:1',
        ]);
        $zone = $user->preferences->timezone ?? $data['zone'];
        $action->handle($user->id, CarbonImmutable::today($zone)->toDateString(), $data);

        return to_route('calendar', ['date' => $data['date'], 'zone' => $zone]);
    }

    public function save(Request $request, ScheduleWeek $scheduler): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user, 403);
        $data = $request->validate([
            'zone' => 'required|timezone', 'start' => 'required|date_format:Y-m-d',
            'weeks' => 'required|integer|between:1,26', 'count' => 'required|integer|between:1,7',
            'routine' => 'required|integer', 'mode' => 'required|in:weekly_fixed,hybrid',
            'distribution' => 'required|in:restart,rotate,custom',
            'scope' => 'required|in:new,day,week,remaining',
            'day' => 'required|integer|between:0,6',
            'revision' => 'required|integer|min:0',
            'days' => 'required|array|list|size:7',
            'days.*' => 'present|array|list|max:4',
            'days.*.*' => 'array:template,time',
            'days.*.*.template' => 'required|integer|min:0',
            'days.*.*.time' => 'nullable|date_format:H:i',
        ], ['days.*.*.template.required' => 'Elige una sesión para cada espacio.']);
        $zone = $user->preferences->timezone ?? $data['zone'];
        $today = CarbonImmutable::today($zone)->toDateString();
        $start = CarbonImmutable::parse($data['start'], 'UTC');
        if ($data['scope'] === 'new' && ($start->dayOfWeekIso !== ($user->preferences->week_starts_on ?? 1) || $start->addDays(6)->toDateString() < $today)) {
            throw ValidationException::withMessages(['start' => 'Elige una semana vigente o futura según tus preferencias.']);
        }
        $scheduler->handle($user->id, $start, $today, $data);

        return to_route('calendar', ['date' => $data['start'], 'zone' => $zone]);
    }
}
