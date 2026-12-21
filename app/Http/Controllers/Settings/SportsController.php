<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\SportsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SportsController extends Controller
{
    private const PROFILE = ['display_name', 'birth_year', 'sex', 'height_cm', 'bio'];

    private const PREFERENCES = ['timezone', 'week_starts_on', 'preferred_weight_unit', 'preferred_distance_unit', 'preferred_body_weight_unit', 'show_seconds'];

    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/Sports', [
            'profile' => $user->sportsProfile()->first()?->only(self::PROFILE),
            'preferences' => $user->preferences()->first()?->only(self::PREFERENCES),
            'zones' => timezone_identifiers_list(),
            'year' => now()->year,
        ]);
    }

    public function update(SportsRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $user = $request->user();
            $user->sportsProfile()->updateOrCreate([], $request->safe()->only(self::PROFILE));
            $user->preferences()->updateOrCreate([], $request->safe()->only(self::PREFERENCES));
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perfil deportivo guardado.']);

        return to_route('sports.edit');
    }
}
