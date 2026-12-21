<?php

namespace App\Queries;

use App\Actions\NutritionAmounts;
use Illuminate\Support\Facades\DB;

class NutritionDiary
{
    /** @return array{day: string, calories: array{value: float, goal: int|float|null}, water: array{value: int, goal: int|float|null}} */
    public function dashboard(int $owner, string $day): array
    {
        $total = 0;
        $entries = DB::table('nutrition_entries')->where('user_id', $owner)->where('day', $day)
            ->select('quantity_milli', 'food_snapshot')->cursor();
        foreach ($entries as $entry) {
            $food = json_decode($entry->food_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $portion = NutritionAmounts::portion(['calories' => $food['nutrients']['calories']], $entry->quantity_milli, $food['basis']);
            $total += $portion['calories'];
        }

        $targets = $this->targets($owner, $day);

        return [
            'day' => $day,
            'calories' => ['value' => $total / 1000, 'goal' => $targets['calories']],
            'water' => ['value' => (int) DB::table('nutrition_water')->where('user_id', $owner)->where('day', $day)->sum('milliliters'), 'goal' => $targets['water']],
        ];
    }

    /** @return array<string, mixed> */
    public function day(int $owner, string $day, string $today): array
    {
        $foods = DB::table('nutrition_foods')->where('user_id', $owner)->orderBy('archived')->orderBy('name')
            ->get(['id', 'name', 'basis', 'nutrients', 'archived'])->map(fn ($food) => [
                'id' => $food->id, 'name' => $food->name, 'basis' => $food->basis, 'archived' => (bool) $food->archived,
                'nutrients' => $this->display(json_decode($food->nutrients, true, 512, JSON_THROW_ON_ERROR)),
            ]);
        $totals = array_fill_keys(NutritionAmounts::NUTRIENTS, 0);
        $entries = DB::table('nutrition_entries')->where('user_id', $owner)->where('day', $day)->orderBy('id')
            ->get(['id', 'food_id', 'meal', 'quantity_milli', 'food_snapshot'])->map(function ($entry) use (&$totals) {
                $food = json_decode($entry->food_snapshot, true, 512, JSON_THROW_ON_ERROR);
                $portion = NutritionAmounts::portion($food['nutrients'], $entry->quantity_milli, $food['basis']);
                foreach ($portion as $key => $value) {
                    $totals[$key] += $value;
                }

                return [
                    'id' => $entry->id, 'foodId' => $entry->food_id, 'name' => $food['name'], 'basis' => $food['basis'],
                    'meal' => $entry->meal, 'quantity' => $entry->quantity_milli / 1000,
                    'nutrients' => $this->display($portion),
                ];
            });
        $water = DB::table('nutrition_water')->where('user_id', $owner)->where('day', $day)->orderBy('id')->get(['id', 'milliliters']);
        $foodDays = DB::table('nutrition_entries')->where('user_id', $owner)->select('day');
        $waterDays = DB::table('nutrition_water')->where('user_id', $owner)->select('day');
        $days = DB::query()->fromSub($foodDays->union($waterDays), 'logged_days')->where('day', '<=', $today)->orderByDesc('day')->limit(10)->pluck('day');

        return [
            'foods' => $foods, 'entries' => $entries, 'water' => $water, 'days' => $days,
            'totals' => $this->display($totals) + ['water' => (int) $water->sum('milliliters')],
            'targets' => $this->targets($owner, $day),
            'currentTargets' => $today === $day ? null : $this->targets($owner, $today),
        ];
    }

    /** @return array<string, int|float|null> */
    private function targets(int $owner, string $day): array
    {
        $stored = DB::table('nutrition_goals')->where('user_id', $owner)
            ->where('effective_on', '<=', $day)->orderByDesc('effective_on')->value('targets');
        if ($stored === null) {
            return array_fill_keys([...NutritionAmounts::NUTRIENTS, 'water'], null);
        }
        $targets = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
        $water = $targets['water'];
        unset($targets['water']);

        return $this->display($targets) + ['water' => $water];
    }

    /** @param array<string, int|null> $milli
     * @return array<string, float|null>
     */
    private function display(array $milli): array
    {
        return array_map(fn (?int $value) => $value === null ? null : $value / 1000, $milli);
    }
}
