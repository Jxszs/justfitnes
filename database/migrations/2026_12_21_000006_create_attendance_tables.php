<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private function identity(Blueprint $t): void
    {
        $t->id();
        $t->ulid()->unique();
        $t->foreignId('user_id')->constrained()->cascadeOnDelete();
        $t->text('notes')->nullable();
        $t->timestamps();
        $t->softDeletes();
    }

    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('scheduled_session_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->foreignId('workout_session_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->string('attendance_status');
            $t->string('source');
            $t->string('declared_completion')->nullable();
            $t->date('recorded_for_date');
            $t->timestamp('recorded_at')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->boolean('absence_confirmed')->default(false);
            $t->boolean('has_detail')->default(false);
            $t->string('sync_status')->default('synced');
            $t->uuid('client_operation_id')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->index(['user_id', 'recorded_for_date']);
        });
        Schema::create('attendance_recoveries', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('original_attendance_record_id')->unique()->constrained('attendance_records');
            $t->foreignId('recovery_attendance_record_id')->nullable()->unique()->constrained('attendance_records')->nullOnDelete();
            $t->foreignId('recovery_workout_session_id')->nullable()->unique()->constrained('workout_sessions')->nullOnDelete();
            $t->foreignId('recovery_scheduled_session_id')->nullable()->unique()->constrained('scheduled_sessions')->nullOnDelete();
            $t->date('recovered_on_date');
            $t->string('strategy');
            $t->string('status');
        });
        // Preserve actual completion dates for workouts already logged in JF-011.
        DB::table('workout_sessions')->whereNull('deleted_at')->whereIn('status', ['completed', 'partial'])->chunkById(100, function ($logs) {
            foreach ($logs as $log) {
                $detail = DB::table('workout_sets as s')->join('workout_exercises as e', 'e.id', '=', 's.workout_exercise_id')
                    ->where('e.workout_session_id', $log->id)->whereNull('e.deleted_at')->whereNull('s.deleted_at')->where('s.is_completed', true)->exists();
                DB::table('attendance_records')->insert([
                    'ulid' => (string) Str::ulid(), 'user_id' => $log->user_id, 'scheduled_session_id' => $log->scheduled_session_id,
                    'workout_session_id' => $log->id, 'attendance_status' => $detail ? 'present' : 'present_no_detail',
                    'source' => 'workout', 'declared_completion' => $log->status, 'recorded_for_date' => $log->started_on_local_date,
                    'recorded_at' => $log->finished_at, 'confirmed_at' => $log->finished_at, 'has_detail' => $detail, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_recoveries');
        Schema::dropIfExists('attendance_records');
    }
};
