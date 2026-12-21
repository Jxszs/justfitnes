<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_revisions', function (Blueprint $t) {
            $t->id();
            $t->ulid()->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('workout_session_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('changed_by_user_id')->constrained('users')->cascadeOnDelete();
            $t->string('entity_type');
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->ulid('entity_ulid')->nullable();
            $t->string('action');
            $t->string('reason')->nullable();
            $t->json('before_json')->nullable();
            $t->json('after_json')->nullable();
            $t->string('source')->default('web');
            $t->uuid('operation_id');
            $t->timestamp('occurred_at');
            $t->timestamps();
            $t->unique(['user_id', 'operation_id']);
            $t->index(['user_id', 'entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_revisions');
    }
};
