<?php

namespace App\Http\Controllers;

use App\Actions\NutritionAmounts;
use App\Models\User;
use App\Queries\NutritionDiary;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NutritionController extends Controller
{
    public function index(Request $request, NutritionDiary $diary): Response
    {
        $user = $this->account($request);
        [$today, $zone] = $this->localDay($request, $user);
        $data = $request->validate(['date' => ['sometimes', 'required', 'date_format:Y-m-d', 'before_or_equal:'.$today]]);
        $day = $data['date'] ?? $today;

        return Inertia::render('Nutrition', ['day' => $day, 'today' => $today, 'zone' => $zone, 'hasAccountZone' => $user->preferences !== null] + $diary->day($user->id, $day, $today));
    }

    public function food(Request $request, ?int $food = null): RedirectResponse
    {
        $user = $this->account($request);
        NutritionAmounts::normalize($request, NutritionAmounts::NUTRIENTS);
        $data = $request->validate([
            'name' => 'required|string|max:120', 'basis' => ['required', Rule::in(NutritionAmounts::BASES)],
        ] + array_fill_keys(NutritionAmounts::NUTRIENTS, 'required|numeric|decimal:0,3|min:0|max:10000'));
        $nutrients = [];
        foreach (NutritionAmounts::NUTRIENTS as $key) {
            $nutrients[$key] = NutritionAmounts::milli($data[$key]);
        }
        $changes = ['name' => $data['name'], 'basis' => $data['basis'], 'nutrients' => json_encode($nutrients, JSON_THROW_ON_ERROR), 'updated_at' => now()];
        if ($food === null) {
            DB::table('nutrition_foods')->insert($changes + ['user_id' => $user->id, 'created_at' => now()]);
        } else {
            $owned = $this->owned('nutrition_foods', $user->id)->where('id', $food);
            abort_unless($owned->exists(), 404);
            $owned->update($changes);
        }

        return back();
    }

    public function archive(Request $request, int $food): RedirectResponse
    {
        $user = $this->account($request);
        $data = $request->validate(['archived' => 'required|boolean']);
        $owned = $this->owned('nutrition_foods', $user->id)->where('id', $food);
        abort_unless($owned->exists(), 404);
        $owned->update(['archived' => $data['archived'], 'updated_at' => now()]);

        return back();
    }

    public function entry(Request $request, ?int $entry = null): RedirectResponse
    {
        $user = $this->account($request);
        [$today, $zone] = $this->localDay($request, $user);
        NutritionAmounts::normalize($request, ['quantity']);
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'meal' => ['required', Rule::in(NutritionAmounts::MEALS)],
            'quantity' => 'required|numeric|decimal:0,3|min:0.001|max:10000',
            'food' => $entry === null ? 'required|integer|min:1' : 'present|nullable|integer|min:1',
        ]);

        DB::transaction(function () use ($user, $entry, $data) {
            $foodId = isset($data['food']) ? (int) $data['food'] : null;
            $changes = ['day' => $data['day'], 'meal' => $data['meal'], 'quantity_milli' => NutritionAmounts::milli($data['quantity']), 'updated_at' => now()];
            $query = $this->owned('nutrition_entries', $user->id)->where('id', $entry);
            $previous = $entry === null ? null : $query->lockForUpdate()->first();
            abort_if($entry !== null && $previous === null, 404);
            if (! $previous || $previous->food_id !== $foodId) {
                $food = $this->owned('nutrition_foods', $user->id)->where('id', $foodId)->where('archived', false)->first(['id', 'name', 'basis', 'nutrients']);
                abort_if(! $food, 404);
                $changes += ['food_id' => $food->id, 'food_snapshot' => json_encode([
                    'name' => $food->name, 'basis' => $food->basis,
                    'nutrients' => json_decode($food->nutrients, true, 512, JSON_THROW_ON_ERROR),
                ], JSON_THROW_ON_ERROR)];
            }
            if ($previous) {
                $query->update($changes);
            } else {
                DB::table('nutrition_entries')->insert($changes + ['user_id' => $user->id, 'created_at' => now()]);
            }
        });

        return to_route('nutrition.index', ['date' => $data['day'], 'zone' => $zone]);
    }

    public function removeEntry(Request $request, int $entry): RedirectResponse
    {
        $user = $this->account($request);
        abort_unless($this->owned('nutrition_entries', $user->id)->where('id', $entry)->delete() === 1, 404);

        return back();
    }

    public function water(Request $request, ?int $drink = null): RedirectResponse
    {
        $user = $this->account($request);
        [$today, $zone] = $this->localDay($request, $user);
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'milliliters' => 'required|integer|min:1|max:10000',
        ]);
        $changes = ['day' => $data['day'], 'milliliters' => $data['milliliters'], 'updated_at' => now()];
        if ($drink === null) {
            DB::table('nutrition_water')->insert($changes + ['user_id' => $user->id, 'created_at' => now()]);
        } else {
            $owned = $this->owned('nutrition_water', $user->id)->where('id', $drink);
            abort_unless($owned->exists(), 404);
            $owned->update($changes);
        }

        return to_route('nutrition.index', ['date' => $data['day'], 'zone' => $zone]);
    }

    public function removeWater(Request $request, int $drink): RedirectResponse
    {
        $user = $this->account($request);
        abort_unless($this->owned('nutrition_water', $user->id)->where('id', $drink)->delete() === 1, 404);

        return back();
    }

    public function goals(Request $request): RedirectResponse
    {
        $user = $this->account($request);
        [$today] = $this->localDay($request, $user);
        NutritionAmounts::normalize($request, NutritionAmounts::NUTRIENTS);
        $data = $request->validate([
            'water' => 'present|nullable|integer|min:1|max:100000',
        ] + array_fill_keys(NutritionAmounts::NUTRIENTS, 'present|nullable|numeric|decimal:0,3|min:0|max:10000'));
        $targets = [];
        foreach (NutritionAmounts::NUTRIENTS as $key) {
            $targets[$key] = $data[$key] === null ? null : NutritionAmounts::milli($data[$key]);
        }
        $targets['water'] = $data['water'] === null ? null : (int) $data['water'];
        DB::table('nutrition_goals')->upsert([[
            'user_id' => $user->id, 'effective_on' => $today, 'targets' => json_encode($targets, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]], ['user_id', 'effective_on'], ['targets', 'updated_at']);

        return back();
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

    private function owned(string $table, int $owner): Builder
    {
        return DB::table($table)->where('user_id', $owner);
    }
}
