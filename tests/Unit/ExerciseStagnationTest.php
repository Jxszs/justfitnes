<?php

use App\Queries\ExerciseStagnation;
use Carbon\CarbonImmutable;

it('evaluates the strict window using real pairs of load and repetitions', function (array $offsets, array $sets, string $status, int $days) {
    $today = CarbonImmutable::parse('2027-02-01', 'UTC');
    $efforts = [];
    foreach ($offsets as $i => $offset) {
        $date = $today->subDays($offset)->toDateString();
        [$kg, $reps] = $sets[$i] ?? $sets[0];
        $efforts[$date] = ['date' => $date, 'workout' => $i + 1, 'kg' => $kg, 'reps' => $reps];
    }
    $result = (new ExerciseStagnation)->assess($efforts, $today, true);
    expect($result['status'])->toBe($status)->and($result['days'])->toBe($days);
})->with([
    'flat at the minimum span' => [[21, 14, 10, 7, 0], [[50, 8]], 'plateau', 21],
    'sixth older entry is outside the sample' => [[35, 28, 21, 14, 7, 0], [[100, 8], [50, 8], [50, 8], [50, 8], [50, 8], [50, 8]], 'plateau', 28],
    'only four days' => [[28, 21, 7, 0], [[50, 8]], 'insufficient', 28],
    'only twenty days' => [[20, 15, 10, 5, 0], [[50, 8]], 'insufficient', 20],
    'older than the 56 day window' => [[57, 42, 28, 14, 0], [[50, 8]], 'insufficient', 42],
    'stale records' => [[50, 43, 36, 29, 22], [[50, 8]], 'stale', 28],
    '21 days old is recent enough' => [[49, 42, 35, 28, 21], [[50, 8]], 'plateau', 28],
    'tolerance includes quarter kg' => [[28, 21, 14, 7, 0], [[50, 8], [50.25, 8]], 'plateau', 28],
    'heavier with the same reps' => [[28, 21, 14, 7, 0], [[50, 8], [50, 8], [50, 8], [52, 8], [52, 8]], 'progress', 28],
    'reps improved with equivalent lb conversion' => [[28, 21, 14, 7, 0], [[50, 8], [50, 8], [50, 8], [50, 8], [49.895, 9]], 'progress', 28],
    'more weight but fewer reps' => [[28, 21, 14, 7, 0], [[50, 8], [50, 8], [50, 8], [50, 8], [55, 7]], 'variable', 28],
    'drop after earlier progress' => [[28, 21, 14, 7, 0], [[50, 8], [50, 8], [50, 8], [55, 8], [52, 8]], 'variable', 28],
    'bodyweight reps' => [[28, 21, 14, 7, 0], [[null, 6], [null, 6], [null, 6], [null, 6], [null, 7]], 'progress', 28],
]);

it('keeps assistance and time-based exercises outside the evaluation', function () {
    $rule = new ExerciseStagnation;
    expect($rule->supports('weight_reps', 'assisted'))->toBeFalse()
        ->and($rule->supports('weight_duration', 'external'))->toBeFalse()
        ->and($rule->supports('reps', 'bodyweight'))->toBeTrue()
        ->and($rule->assess([], CarbonImmutable::parse('2027-02-01'), false)['status'])->toBe('unsupported');
});
