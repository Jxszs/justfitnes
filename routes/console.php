<?php

use App\Actions\RoutineLifecycle;
use App\Actions\WorkoutTrash;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('routines:expire', function (RoutineLifecycle $routines) {
    $routines->synchronize();
})->purpose('Sincroniza activaciones y vencimientos de rutinas en la zona horaria del usuario')->everyMinute();

Artisan::command('workouts:purge-expired', function (WorkoutTrash $trash) {
    $this->info('Entrenamientos vencidos eliminados: '.$trash->expire());
})->purpose('Vacía elementos de papelera después de 30 días')->daily();
