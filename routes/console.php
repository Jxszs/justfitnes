<?php

use App\Actions\WorkoutTrash;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('routines:expire', function () {
    DB::table('routines as r')->leftJoin('user_preferences as p', 'p.user_id', '=', 'r.user_id')
        ->where('r.status', 'active')->whereNotNull('r.ends_on')
        ->select(['r.id', 'r.ends_on', 'p.timezone'])->chunkById(200, function ($plans) {
            foreach ($plans as $plan) {
                if ($plan->ends_on < now($plan->timezone ?? 'UTC')->toDateString()) {
                    DB::table('routines')->where('id', $plan->id)->where('status', 'active')->where('ends_on', $plan->ends_on)
                        ->update(['status' => 'ended', 'is_main' => false, 'updated_at' => now()]);
                }
            }
        }, 'r.id', 'id');
})->purpose('Finaliza rutinas después del último día en la zona horaria del usuario')->hourly();

Artisan::command('workouts:purge-expired', function (WorkoutTrash $trash) {
    $this->info('Entrenamientos vencidos eliminados: '.$trash->expire());
})->purpose('Vacía elementos de papelera después de 30 días')->daily();
