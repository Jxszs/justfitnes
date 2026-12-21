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
        Schema::create('training_splits', function (Blueprint $t) {
            $this->identity($t);
            $t->string('name');
            $t->string('split_type')->default('fixed');
            $t->unsignedSmallInteger('days_per_cycle')->nullable();
            $t->text('description')->nullable();
            $t->boolean('is_archived')->default(false);
        });
        Schema::create('routines', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('training_split_id')->nullable()->constrained();
            $t->string('name');
            $t->string('goal')->nullable();
            $t->string('status')->default('draft');
            $t->boolean('is_main')->default(false);
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->timestamp('activated_at')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->index(['user_id', 'status']);
        });
        Schema::create('routine_versions', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('routine_id')->constrained()->cascadeOnDelete();
            $t->foreignId('source_version_id')->nullable()->constrained('routine_versions')->nullOnDelete();
            $t->foreignId('created_by_user_id')->constrained('users');
            $t->unsignedInteger('version_number');
            $t->string('status')->default('published');
            $t->timestamp('published_at');
            $t->string('change_scope')->default('rest_plan');
            $t->text('notes')->nullable();
            $t->json('snapshot');
            $t->unique(['routine_id', 'version_number']);
        });
        Schema::create('session_templates', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('routine_version_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('slug')->nullable();
            $t->unsignedSmallInteger('order_index');
            $t->string('day_label')->nullable();
            $t->unsignedSmallInteger('estimated_duration_min')->nullable();
            $t->text('notes')->nullable();
            $t->boolean('is_archived')->default(false);
            $t->unique(['routine_version_id', 'order_index']);
        });
        Schema::create('template_exercises', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('session_template_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exercise_id')->constrained();
            $t->foreignId('exercise_variant_id')->nullable()->constrained();
            $t->unsignedSmallInteger('order_index');
            $t->string('block_type')->default('main');
            $t->unsignedSmallInteger('target_sets_count');
            $t->boolean('is_optional')->default(false);
            $this->targets($t);
            $t->unique(['session_template_id', 'order_index']);
        });
        Schema::create('template_sets', function (Blueprint $t) {
            $this->identity($t);
            $t->foreignId('template_exercise_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('set_number');
            $t->string('set_purpose')->default('work');
            $t->string('measurement_type');
            $t->string('target_load_type')->nullable();
            $t->string('target_load_scope')->nullable();
            $t->decimal('target_distance_value', 10, 3)->nullable();
            $t->string('target_distance_unit')->nullable();
            $this->targets($t);
            $t->unique(['template_exercise_id', 'set_number']);
        });
    }

    private function targets(Blueprint $t): void
    {
        $t->unsignedSmallInteger('target_reps_min')->nullable();
        $t->unsignedSmallInteger('target_reps_max')->nullable();
        $t->unsignedBigInteger('target_weight_milli')->nullable();
        $t->string('target_weight_unit')->nullable();
        $t->unsignedInteger('target_duration_seconds')->nullable();
        $t->unsignedInteger('rest_seconds')->nullable();
        $t->text('notes')->nullable();
    }

    public function down(): void
    {
        foreach (['template_sets', 'template_exercises', 'session_templates', 'routine_versions', 'routines', 'training_splits'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
