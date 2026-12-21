<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\ExerciseController;
use App\Http\Controllers\HistoryController;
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
    Route::get('dashboard', [WeekController::class, 'dashboard'])->name('dashboard');
    Route::get('routines', [RoutineController::class, 'index'])->name('routines');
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
