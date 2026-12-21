<?php

use App\Http\Controllers\ExerciseController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'Welcome', ['canRegister' => Features::enabled(Features::registration())])->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::inertia('routines', 'Routines')->name('routines');
    Route::get('exercises', [ExerciseController::class, 'index'])->name('exercises');
    Route::post('exercises', [ExerciseController::class, 'save'])->name('catalog.store');
    Route::put('exercises/{exercise}', [ExerciseController::class, 'save'])->whereNumber('exercise')->name('catalog.update');
    Route::patch('exercises/{exercise}/archive', [ExerciseController::class, 'archive'])->whereNumber('exercise')->name('catalog.archive');
    Route::inertia('calendar', 'Calendar')->name('calendar');
    Route::inertia('history', 'History')->name('history');
    Route::inertia('progress', 'Progress')->name('progress');
});

require __DIR__.'/settings.php';
