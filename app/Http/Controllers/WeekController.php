<?php

namespace App\Http\Controllers;

use App\Actions\ScheduleWeek;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WeekController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $user = $request->user();
        abort_if(! $user, 403);
        // Cover both sides of midnight when the browser supplies the time zone.
        $today = CarbonImmutable::today($user->preferences->timezone ?? 'UTC');
        $start = $today->subDays(8)->toDateString();
        $end = $today->addDays(8)->toDateString();

        return Inertia::render('Dashboard', [
            'agenda' => DB::table('scheduled_sessions as s')->join('session_templates as t', 's.session_template_id', '=', 't.id')
                ->where('s.user_id', $user->id)->whereNull('s.deleted_at')->whereBetween('s.scheduled_date', [$start, $end])
                ->orderBy('s.scheduled_date')->orderBy('s.order_index')->get(['s.scheduled_date', 's.scheduled_time', 't.name']),
            'ranges' => DB::table('weekly_plans')->where('user_id', $user->id)->whereNull('deleted_at')
                ->where('week_start_date', '<=', $end)->where('week_end_date', '>=', $start)->get(['week_start_date', 'week_end_date', 'week_kind']),
        ]);
    }

    public function index(Request $request, ScheduleWeek $scheduler): Response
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
            $week->period_revision = DB::table('weekly_plans')->where('training_period_id', $week->training_period_id)->sum('revision');
        }
        $slots = $week ? DB::table('scheduled_sessions')->where('weekly_plan_id', $week->id)->where('user_id', $user->id)->whereNull('deleted_at')
            ->orderBy('scheduled_date')->orderBy('order_index')->get(['scheduled_date', 'scheduled_time', 'session_template_id', 'snapshot', 'planning_status']) : collect([]);
        foreach ($slots as $slot) {
            $slot->snapshot = json_decode($slot->snapshot, true, 512, JSON_THROW_ON_ERROR);
        }

        return Inertia::render('Calendar', [
            'today' => $today, 'zone' => $zone, 'start' => $start->toDateString(), 'week' => $week, 'slots' => $slots,
            'options' => $scheduler->templates($user->id)->values(),
            'saved' => DB::table('weekly_plans')->where('user_id', $user->id)->whereNull('deleted_at')->orderByDesc('week_start_date')->pluck('week_start_date'),
        ]);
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
            'days.*.*.template' => 'required|integer|min:1',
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
