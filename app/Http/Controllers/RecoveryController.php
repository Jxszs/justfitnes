<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Queries\RecoveryDiary;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class RecoveryController extends Controller
{
    public function index(Request $request, RecoveryDiary $diary): Response
    {
        $user = $this->account($request);
        [$today, $zone] = $this->localDay($request, $user);
        $data = $request->validate(['date' => ['sometimes', 'required', 'date_format:Y-m-d', 'before_or_equal:'.$today]]);
        $day = $data['date'] ?? $today;
        Inertia::encryptHistory($request->isSecure());
        $response = Inertia::render('Recovery', [
            'day' => $day, 'today' => $today, 'zone' => $zone, 'hasAccountZone' => $user->preferences !== null, 'sleepGoal' => $diary->goal($user->id, $today),
        ] + $diary->view($user->id, CarbonImmutable::parse($day, 'UTC'), $today))->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function save(Request $request): RedirectResponse
    {
        $user = $this->account($request);
        [$today, $zone] = $this->localDay($request, $user);
        if (is_string($request->input('sleepHours'))) {
            $request->merge(['sleepHours' => str_replace(',', '.', $request->input('sleepHours'))]);
        }
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'id' => 'present|nullable|integer|min:1',
            'revision' => 'required|integer|min:0',
            'sleepHours' => 'nullable|numeric|decimal:0,2|between:0,24',
            'sleepQuality' => 'nullable|integer|between:1,5',
            'energy' => 'nullable|integer|between:1,5',
            'fatigue' => 'nullable|integer|between:1,5',
            'notes' => 'nullable|string|max:500',
        ], [
            'day.before_or_equal' => 'Selecciona hoy o una fecha anterior.',
            'sleepHours.*' => 'Escribe entre 0 y 24 horas con hasta dos decimales.',
            'sleepQuality.*' => 'Selecciona una calidad del sueño entre 1 y 5.',
            'energy.*' => 'Selecciona un nivel de energía entre 1 y 5.',
            'fatigue.*' => 'Selecciona un nivel de fatiga entre 1 y 5.',
            'notes.max' => 'La nota puede tener hasta 500 caracteres.',
        ]);
        if (! isset($data['sleepHours']) && ! isset($data['sleepQuality'])
            && ! isset($data['energy']) && ! isset($data['fatigue'])) {
            throw ValidationException::withMessages(['sleepHours' => 'Añade al menos un dato de sueño, energía o fatiga.']);
        }

        DB::transaction(function () use ($user, $data) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $owned = DB::table('recovery_entries')->where('user_id', $user->id)->where('day', $data['day']);
            $existing = $owned->lockForUpdate()->first();
            $id = isset($data['id']) ? (int) $data['id'] : null;
            $revision = (int) $data['revision'];
            if (($existing->id ?? null) !== $id || ($existing->revision ?? 0) !== $revision) {
                $this->stale();
            }
            $changes = [
                'sleep_hundredths' => isset($data['sleepHours']) ? (int) round((float) $data['sleepHours'] * 100) : null,
                'sleep_quality' => $data['sleepQuality'] ?? null, 'energy' => $data['energy'] ?? null,
                'fatigue' => $data['fatigue'] ?? null, 'notes' => $data['notes'] ?? null,
                'revision' => $revision + 1, 'updated_at' => now(),
            ];
            if ($existing) {
                $owned->update($changes);
            } else {
                DB::table('recovery_entries')->insert($changes + ['user_id' => $user->id, 'day' => $data['day'], 'created_at' => now()]);
            }
        });

        return to_route('recovery.index', ['date' => $data['day'], 'zone' => $zone]);
    }

    public function goal(Request $request): RedirectResponse
    {
        $user = $this->account($request);
        [$today] = $this->localDay($request, $user);
        if (is_string($request->input('hours'))) {
            $request->merge(['hours' => str_replace(',', '.', $request->input('hours'))]);
        }
        $data = $request->validate(['hours' => 'present|nullable|numeric|decimal:0,2|between:0.01,24']);
        DB::table('recovery_goals')->upsert([[
            'user_id' => $user->id, 'effective_on' => $today,
            'sleep_hundredths' => $data['hours'] === null ? null : (int) round((float) $data['hours'] * 100),
            'created_at' => now(), 'updated_at' => now(),
        ]], ['user_id', 'effective_on'], ['sleep_hundredths', 'updated_at']);

        return back();
    }

    public function destroy(Request $request, int $entry): RedirectResponse
    {
        $user = $this->account($request);
        [, $zone] = $this->localDay($request, $user);
        $data = $request->validate(['revision' => 'required|integer|min:1']);
        $day = DB::transaction(function () use ($user, $entry, $data) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $owned = DB::table('recovery_entries')->where('user_id', $user->id)->where('id', $entry);
            $row = $owned->lockForUpdate()->first();
            abort_if(! $row, 404);
            if ($row->revision !== (int) $data['revision']) {
                $this->stale();
            }
            $owned->delete();

            return $row->day;
        });

        return to_route('recovery.index', ['date' => $day, 'zone' => $zone]);
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['entry' => 'El registro cambió en otra pestaña o dispositivo. Recarga el día antes de guardar.']);
    }

    private function account(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** @return array{string, string} */
    private function localDay(Request $request, User $user): array
    {
        $data = $request->validate(['zone' => 'sometimes|required|timezone']);
        $zone = $user->preferences->timezone ?? $data['zone'] ?? 'UTC';

        return [now($zone)->toDateString(), $zone];
    }
}
