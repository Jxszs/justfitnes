<?php

namespace App\Actions;

use Illuminate\Http\Request;

class NutritionAmounts
{
    public const NUTRIENTS = ['calories', 'protein', 'carbs', 'fat'];

    public const BASES = ['100g', '100ml', 'serving'];

    public const MEALS = ['breakfast', 'lunch', 'dinner', 'snack', 'other'];

    /** @param list<string> $fields */
    public static function normalize(Request $request, array $fields): void
    {
        foreach ($fields as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $request->merge([$field => str_replace(',', '.', $value)]);
            }
        }
    }

    public static function milli(int|float|string $value): int
    {
        return (int) round((float) $value * 1000);
    }

    /** @param array<string, int> $nutrients
     * @return array<string, int>
     */
    public static function portion(array $nutrients, int $quantity, string $basis): array
    {
        $denominator = $basis === 'serving' ? 1000 : 100000;

        return array_map(fn (int $amount) => intdiv($amount * $quantity + intdiv($denominator, 2), $denominator), $nutrients);
    }
}
