<?php

namespace App\Queries;

use Carbon\CarbonImmutable;

/**
 * @phpstan-type Effort array{date: string, workout: int, kg: ?float, reps: int}
 * @phpstan-type Assessment array{status: string, days: int, efforts: list<Effort>}
 */
class ExerciseStagnation
{
    public const SAMPLE_DAYS = 5;

    private const MIN_SPAN_DAYS = 21;

    private const WINDOW_DAYS = 56;

    private const MAX_AGE_DAYS = 21;

    private const LOAD_TOLERANCE_KG = 0.25;

    public function supports(string $mode, ?string $load): bool
    {
        return ($mode === 'weight_reps' && in_array($load, ['external', 'added'], true))
            || (in_array($mode, ['weight_reps', 'reps'], true) && $load === 'bodyweight');
    }

    /** @param array<string, Effort> $efforts
     * @return Assessment
     */
    public function assess(array $efforts, CarbonImmutable $today, bool $supported): array
    {
        if (! $supported) {
            return ['status' => 'unsupported', 'days' => 0, 'efforts' => []];
        }

        $start = $today->subDays(self::WINDOW_DAYS)->toDateString();
        $end = $today->toDateString();
        $cutoff = $today->subDays(self::MAX_AGE_DAYS)->toDateString();
        ksort($efforts);
        $sample = array_slice(array_values(array_filter($efforts, fn ($effort) => $effort['date'] >= $start && $effort['date'] <= $end)), -self::SAMPLE_DAYS);
        $result = ['status' => 'insufficient', 'days' => 0, 'efforts' => $sample];
        if ($sample === []) {
            return $result;
        }

        $first = $sample[0];
        $last = $sample[count($sample) - 1];
        $result['days'] = (int) CarbonImmutable::parse($first['date'])->diffInDays(CarbonImmutable::parse($last['date']));
        if ($last['date'] < $cutoff) {
            $result['status'] = 'stale';

            return $result;
        }
        if (count($sample) < self::SAMPLE_DAYS || $result['days'] < self::MIN_SPAN_DAYS) {
            return $result;
        }

        $reps = array_column($sample, 'reps');
        $loads = array_map(fn ($effort) => $effort['kg'] ?? 0.0, $sample);
        if (max($reps) === min($reps) && round(max($loads) - min($loads), 3) <= self::LOAD_TOLERANCE_KG) {
            $result['status'] = 'plateau';

            return $result;
        }

        $comparisons = array_map(fn ($previous) => $this->compare($last, $previous), array_slice($sample, 0, -1));
        $result['status'] = $comparisons[0] === 'better' && array_diff($comparisons, ['better', 'equal']) === [] ? 'progress' : 'variable';

        return $result;
    }

    /** @param Effort $current
     * @param  Effort  $previous
     */
    private function compare(array $current, array $previous): string
    {
        $change = round(($current['kg'] ?? 0) - ($previous['kg'] ?? 0), 3);
        $load = abs($change) <= self::LOAD_TOLERANCE_KG ? 0 : ($change <=> 0);
        $reps = $current['reps'] <=> $previous['reps'];
        if ($load === 0 && $reps === 0) {
            return 'equal';
        }

        return $load >= 0 && $reps >= 0 ? 'better' : 'variable';
    }
}
