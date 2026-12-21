<?php

use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'Welcome', ['canRegister' => Features::enabled(Features::registration())])->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::inertia('routines', 'Routines')->name('routines');
    Route::inertia('exercises', 'Exercises')->name('exercises');
    Route::inertia('calendar', 'Calendar')->name('calendar');
    Route::inertia('history', 'History')->name('history');
    Route::inertia('progress', 'Progress')->name('progress');
});

require __DIR__.'/settings.php';
