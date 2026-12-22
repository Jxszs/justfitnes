<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anatomy_nodes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('muscle_group_id')->constrained();
            $t->foreignId('parent_id')->nullable()->constrained('anatomy_nodes');
            $t->string('slug')->unique();
            $t->string('name');
            $t->string('level');
            $t->string('map_zone')->nullable();
            $t->timestamps();
        });

        Schema::create('library_exercises', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 160);
            $t->unsignedInteger('revision');
            $t->unique(['slug', 'revision']);
            $t->foreignId('variant_of')->nullable()->constrained('library_exercises');
            $t->string('name');
            $t->json('aliases')->nullable();
            $t->string('type');
            $t->string('tracking_mode');
            $t->string('movement')->nullable();
            $t->json('equipment_slugs')->nullable();
            $t->text('instructions')->nullable();
            $t->json('sources');
            $t->json('media')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });

        Schema::create('library_muscles', function (Blueprint $t) {
            $t->foreignId('library_exercise_id')->constrained()->cascadeOnDelete();
            $t->foreignId('anatomy_node_id')->constrained();
            $t->enum('role', ['primary', 'secondary', 'stabilizer']);
            $t->primary(['library_exercise_id', 'anatomy_node_id'], 'library_muscle_key');
        });

        Schema::create('exercise_library_links', function (Blueprint $t) {
            $t->foreignId('exercise_id')->primary()->constrained()->cascadeOnDelete();
            $t->foreignId('library_exercise_id')->constrained();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_library_links');
        Schema::dropIfExists('library_muscles');
        Schema::dropIfExists('library_exercises');
        Schema::dropIfExists('anatomy_nodes');
    }
};
