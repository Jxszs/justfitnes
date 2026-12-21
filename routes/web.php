<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\CoachingController;
use App\Http\Controllers\ExerciseController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\NutritionController;
use App\Http\Controllers\RecoveryController;
use App\Http\Controllers\RoutineController;
use App\Http\Controllers\WeekController;
use App\Http\Controllers\WorkoutController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'Welcome', ['canRegister' => Features::enabled(Features::registration())])->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('calendar/{slot}/attendance', [AttendanceController::class, 'store'])->whereNumber('slot')->name('attendance.store');
    Route::post('workouts', [WorkoutController::class, 'start'])->name('workouts.start');
    Route::get('workouts/{workout}', [WorkoutController::class, 'show'])->whereNumber('workout')->name('workouts.show');
    Route::patch('workouts/{workout}', [WorkoutController::class, 'change'])->whereNumber('workout')->middleware('throttle:120,1')->name('workouts.change');
    Route::prefix('coaching')->name('coaching.')->group(function () {
        Route::get('/', [CoachingController::class, 'index'])->name('index');
        Route::post('/invitations', [CoachingController::class, 'invite'])->middleware('throttle:10,1')->name('invite');
        Route::get('/athletes/{link}', [CoachingController::class, 'athlete'])->whereNumber('link')->name('athlete');
        Route::patch('/links/{link}', [CoachingController::class, 'consent'])->whereNumber('link')->name('consent');
        Route::delete('/links/{link}', [CoachingController::class, 'revoke'])->whereNumber('link')->name('revoke');
        Route::post('/links/{link}/proposals', [CoachingController::class, 'propose'])->whereNumber('link')->middleware('throttle:20,1')->name('propose');
        Route::patch('/links/{link}/proposals/{proposal}', [CoachingController::class, 'decide'])->whereNumber(['link', 'proposal'])->name('decide');
    });

    Route::prefix('nutrition')->name('nutrition.')->group(function () {
        Route::get('/', [NutritionController::class, 'index'])->name('index');
        Route::post('/foods', [NutritionController::class, 'food'])->name('addFood');
        Route::put('/foods/{food}', [NutritionController::class, 'food'])->whereNumber('food')->name('editFood');
        Route::patch('/foods/{food}/archive', [NutritionController::class, 'archive'])->whereNumber('food')->name('archiveFood');
        Route::post('/entries', [NutritionController::class, 'entry'])->name('addEntry');
        Route::put('/entries/{entry}', [NutritionController::class, 'entry'])->whereNumber('entry')->name('editEntry');
        Route::delete('/entries/{entry}', [NutritionController::class, 'removeEntry'])->whereNumber('entry')->name('removeEntry');
        Route::post('/water', [NutritionController::class, 'water'])->name('addWater');
        Route::put('/water/{drink}', [NutritionController::class, 'water'])->whereNumber('drink')->name('editWater');
        Route::delete('/water/{drink}', [NutritionController::class, 'removeWater'])->whereNumber('drink')->name('removeWater');
        Route::put('/goals', [NutritionController::class, 'goals'])->name('goals');
    });

    Route::prefix('recovery')->name('recovery.')->group(function () {
        Route::get('/', [RecoveryController::class, 'index'])->name('index');
        Route::put('/goal', [RecoveryController::class, 'goal'])->name('goal');
        Route::put('/entry', [RecoveryController::class, 'save'])->name('save');
        Route::delete('/entries/{entry}', [RecoveryController::class, 'destroy'])->whereNumber('entry')->name('destroy');
    });

    Route::get('dashboard', [WeekController::class, 'dashboard'])->name('dashboard');
    Route::get('routines', [RoutineController::class, 'index'])->name('routines');
    Route::post('routines/starters', [RoutineController::class, 'importStarter'])->name('plans.importStarter');
    Route::post('routines', [RoutineController::class, 'save'])->name('plans.store');
    Route::put('routines/{routine}', [RoutineController::class, 'save'])->whereNumber('routine')->name('plans.update');
    Route::patch('routines/{routine}', [RoutineController::class, 'transition'])->whereNumber('routine')->name('plans.transition');
    Route::get('exercises', [ExerciseController::class, 'index'])->name('exercises');
    Route::post('exercises', [ExerciseController::class, 'save'])->name('catalog.store');
    Route::put('exercises/{exercise}', [ExerciseController::class, 'save'])->whereNumber('exercise')->name('catalog.update');
    Route::patch('exercises/{exercise}/archive', [ExerciseController::class, 'archive'])->whereNumber('exercise')->name('catalog.archive');
    Route::get('calendar', [WeekController::class, 'index'])->name('calendar');
    Route::post('calendar/reschedule', [WeekController::class, 'reschedule'])->name('planning.reschedule');
    Route::post('calendar/weeks', [WeekController::class, 'save'])->name('planning.save');
    Route::get('history', [HistoryController::class, 'index'])->name('history');
    Route::post('history/{entry}', [HistoryController::class, 'change'])->whereNumber('entry')->name('corrections.change');
    Route::get('progress/exercises', [HistoryController::class, 'exercisePerformance'])->name('exercisePerformance');
    Route::get('progress', [HistoryController::class, 'progress'])->name('progress');
});

require __DIR__.'/settings.php';
