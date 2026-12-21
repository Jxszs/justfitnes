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
        $t->timestamps();
        $t->softDeletes();
    }

    public function up(): void
    {
        Schema::create('training_periods', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('routine_id')->constrained();
            $t->foreignId('routine_version_id')->constrained();
            $t->string('name')->nullable();
            $t->string('planning_mode');
            $t->string('distribution');
            $t->unsignedTinyInteger('training_days');
            $t->string('status')->default('active');
            $t->date('starts_on');
            $t->date('ends_on');
            $t->boolean('auto_activate')->default(false);
            $t->boolean('requires_confirmation')->default(false);
            $t->timestamp('activated_at')->nullable();
            $t->boolean('is_main')->default(false);
            $t->text('notes')->nullable();
        });
        Schema::create('weekly_plans', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('training_period_id')->constrained()->cascadeOnDelete();
            $t->date('week_start_date');
            $t->date('week_end_date');
            $t->string('week_kind')->default('habitual');
            $t->string('adaptation_reason')->nullable();
            $t->boolean('is_locked')->default(false);
            $t->unsignedInteger('revision')->default(1);
            $t->text('notes')->nullable();
            $t->unique(['user_id', 'week_start_date']);
        });
        Schema::create('scheduled_sessions', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('training_period_id')->constrained()->cascadeOnDelete();
            $t->foreignId('weekly_plan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('session_template_id')->nullable()->constrained();
            $t->foreignId('routine_version_id')->nullable()->constrained();
            $t->foreignId('moved_from_session_id')->nullable()->constrained('scheduled_sessions')->nullOnDelete();
            $t->date('original_scheduled_date');
            $t->date('scheduled_date');
            $t->time('scheduled_time')->nullable();
            $t->unsignedSmallInteger('order_index');
            $t->unsignedSmallInteger('duration_estimate_min')->nullable();
            $t->string('planning_status')->default('planned');
            $t->string('session_kind')->default('planned');
            $t->boolean('is_extraordinary')->default(false);
            $t->boolean('is_recovery_slot')->default(false);
            $t->string('source_type')->default('routine');
            $t->text('notes')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->json('snapshot');
            $t->index(['user_id', 'scheduled_date']);
        });
        Schema::create('scheduled_session_exercises', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('scheduled_session_id')->constrained()->cascadeOnDelete();
            $t->foreignId('source_template_exercise_id')->nullable()->constrained('template_exercises');
            $t->foreignId('exercise_id')->constrained();
            $t->foreignId('exercise_variant_id')->nullable()->constrained();
            $t->unsignedSmallInteger('order_index');
            $t->string('block_type')->default('main');
            $t->unsignedSmallInteger('target_sets_count');
            $t->unsignedSmallInteger('target_reps_min')->nullable();
            $t->unsignedSmallInteger('target_reps_max')->nullable();
            $t->unsignedBigInteger('target_weight_milli')->nullable();
            $t->string('target_weight_unit')->nullable();
            $t->unsignedInteger('target_duration_seconds')->nullable();
            $t->unsignedInteger('rest_seconds')->nullable();
            $t->boolean('is_optional')->default(false);
            $t->text('notes')->nullable();
            $t->date('applies_from_date')->nullable();
            $t->date('applies_to_date')->nullable();
            $t->string('change_scope')->nullable();
            $t->unique(['scheduled_session_id', 'order_index'], 'scheduled_exercise_order');
        });
    }

    public function down(): void
    {
        foreach (['scheduled_session_exercises', 'scheduled_sessions', 'weekly_plans', 'training_periods'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
