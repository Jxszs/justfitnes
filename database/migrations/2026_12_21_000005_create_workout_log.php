<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function identity(Blueprint $t): void
    {
        $t->id();
        $t->ulid()->unique();
        $t->foreignId('user_id')->constrained()->cascadeOnDelete();
        $t->unsignedInteger('version')->default(1);
        $t->string('sync_status')->default('synced');
        $t->uuid('client_operation_id')->nullable();
        $t->text('notes')->nullable();
        $t->timestamps();
        $t->softDeletes();
    }

    public function up(): void
    {
        Schema::create('workout_sessions', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('scheduled_session_id')->nullable()->constrained();
            $t->foreignId('routine_version_id')->nullable()->constrained();
            $t->foreignId('session_template_id')->nullable()->constrained();
            $t->string('name');
            $t->string('status')->default('in_progress');
            $t->string('execution_kind');
            $t->string('prior_planning_status')->nullable();
            $t->timestamp('started_at');
            foreach (['paused_at', 'resumed_at', 'finished_at', 'last_synced_at', 'purge_after_at'] as $column) {
                $t->timestamp($column)->nullable();
            }
            $t->unsignedInteger('duration_seconds')->default(0);
            $t->string('local_timezone');
            $t->date('started_on_local_date');
            $t->unsignedTinyInteger('perceived_effort')->nullable();
            $t->boolean('is_legacy_detail_missing')->default(false);
            $t->string('completion_declared_by_user')->nullable();
            $t->string('source_device_id')->nullable();
            $t->foreignId('deleted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unique(['user_id', 'client_operation_id']);
            $t->index(['user_id', 'status']);
            $t->index(['scheduled_session_id', 'status']);
        });
        Schema::create('workout_exercises', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('workout_session_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exercise_id')->constrained();
            $t->foreignId('exercise_variant_id')->nullable()->constrained();
            $t->foreignId('original_exercise_id')->nullable()->constrained('exercises');
            $t->foreignId('template_exercise_id')->nullable()->constrained();
            $t->string('name_snapshot');
            $t->string('variant_snapshot')->nullable();
            $t->string('tracking_mode');
            $t->unsignedSmallInteger('order_index');
            $t->string('block_type')->default('main');
            $t->boolean('is_extra')->default(false);
            $t->boolean('is_substitution')->default(false);
            $t->string('substitution_reason')->nullable();
            $t->index(['workout_session_id', 'order_index']);
        });
        Schema::create('workout_sets', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('workout_exercise_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('set_number');
            $t->string('set_purpose')->default('work');
            $t->string('technique_type')->default('standard');
            $t->string('measurement_type');
            $t->unsignedSmallInteger('planned_reps_min')->nullable();
            $t->unsignedSmallInteger('planned_reps_max')->nullable();
            $t->unsignedSmallInteger('actual_reps')->nullable();
            foreach (['planned', 'actual'] as $prefix) {
                $t->unsignedBigInteger($prefix.'_weight_milli')->nullable();
                $t->string($prefix.'_weight_unit')->nullable();
                $t->string($prefix.'_load_type')->nullable();
                $t->string($prefix.'_load_scope')->nullable();
                $t->unsignedInteger($prefix.'_duration_seconds')->nullable();
                $t->decimal($prefix.'_distance', 10, 3)->nullable();
                $t->string($prefix.'_distance_unit')->nullable();
            }
            $t->boolean('is_unilateral')->default(false);
            $t->string('side')->default('both');
            $t->unsignedInteger('rest_seconds_actual')->nullable();
            $t->decimal('rpe', 3, 1)->nullable();
            $t->boolean('reached_failure')->default(false);
            $t->boolean('is_completed')->default(false);
            $t->timestamp('completed_at')->nullable();
            $t->boolean('is_extra')->default(false);
            $t->boolean('is_precopied')->default(false);
            $t->unique(['workout_exercise_id', 'set_number']);
        });
        Schema::create('workout_operations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workout_session_id')->constrained()->cascadeOnDelete();
            $t->uuid('operation_id');
            $t->string('action');
            $t->unsignedInteger('version');
            $t->timestamp('created_at');
            $t->unique(['workout_session_id', 'operation_id']);
        });
    }

    public function down(): void
    {
        foreach (['workout_operations', 'workout_sets', 'workout_exercises', 'workout_sessions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
