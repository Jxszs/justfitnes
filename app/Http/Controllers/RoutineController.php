<?php

namespace App\Http\Controllers;

use App\Actions\PublishRoutine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoutineController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);
        $plans = DB::table('routines')->where('user_id', $user->id)->whereNull('deleted_at')
            ->orderByDesc('is_main')->orderByDesc('updated_at')->get(['id', 'status', 'name']);
        $versions = DB::table('routine_versions')->where('user_id', $user->id)
            ->orderByDesc('version_number')->get(['routine_id', 'version_number', 'snapshot', 'published_at']);
        foreach ($versions as $version) {
            $version->snapshot = json_decode($version->snapshot, true, 512, JSON_THROW_ON_ERROR);
        }
        $history = $versions->groupBy('routine_id');
        foreach ($plans as $plan) {
            $plan->versions = $history->get($plan->id);
        }
        $catalog = DB::table('exercises')->where('user_id', $user->id)->where('is_archived', false)->whereNull('deleted_at')
            ->orderBy('normalized_name')->get(['id', 'name', 'tracking_mode', 'default_weight_unit']);
        $variants = DB::table('exercise_variants')->where('user_id', $user->id)
            ->whereNull('deleted_at')->get(['id', 'name', 'exercise_id'])->groupBy('exercise_id');
        foreach ($catalog as $item) {
            $item->variants = $variants->get($item->id, []);
        }

        return Inertia::render('Routines', [
            'plans' => $plans, 'catalog' => $catalog,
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

    public function transition(Request $request, int $routine): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        $action = $request->validate(['action' => 'required|in:activate,archive,restore'])['action'];
        DB::transaction(function () use ($user, $routine, $action) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $owned = DB::table('routines')->where('user_id', $user->id)->whereNull('deleted_at');
            $target = (clone $owned)->where('id', $routine);
            $plan = $target->first();
            abort_if($plan === null, 404);
            if ($action === 'activate') {
                $today = now($user->preferences->timezone ?? 'UTC')->toDateString();
                $version = DB::table('routine_versions')->where('routine_id', $routine)->where('status', 'published')->value('id');
                $templates = DB::table('session_templates')->where('routine_version_id', $version)->where('is_archived', false);
                $missing = ! $templates->exists() || $templates
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('template_exercises')->whereColumn('session_template_id', 'session_templates.id'))->exists();
                $unavailable = DB::table('template_exercises as t')->join('session_templates as s', 's.id', '=', 't.session_template_id')
                    ->join('exercises as e', 'e.id', '=', 't.exercise_id')->leftJoin('exercise_variants as v', 'v.id', '=', 't.exercise_variant_id')
                    ->where('s.routine_version_id', $version)->where('s.is_archived', false)->where(fn ($q) => $q->where('e.is_archived', true)->orWhereNotNull('e.deleted_at')->orWhereNotNull('v.deleted_at'))->exists();
                if ($plan->status !== 'draft' || ! $version || $missing || $unavailable || ($plan->starts_on && $plan->starts_on > $today) || ($plan->ends_on && $plan->ends_on < $today)) {
                    throw ValidationException::withMessages(['action' => 'Revisa las fechas y completa todas las sesiones con ejercicios y variantes disponibles antes de activar.']);
                }
                $owned->where('is_main', true)->update(['is_main' => false, 'status' => 'ended', 'updated_at' => now()]);
                $changes = ['status' => 'active', 'is_main' => true, 'activated_at' => now()];
            } elseif ($action === 'archive') {
                $changes = ['status' => 'archived', 'is_main' => false, 'archived_at' => now()];
            } else {
                abort_unless($plan->status === 'archived', 409);
                $changes = ['status' => 'draft', 'archived_at' => null, 'activated_at' => null];
            }
            $target->update($changes + ['updated_at' => now()]);
        });

        return back();
    }
}
