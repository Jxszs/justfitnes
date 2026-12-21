<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nutrition_foods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('basis', 8);
            $table->json('nutrients');
            $table->boolean('archived')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'archived']);
        });

        Schema::create('nutrition_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('food_id')->nullable()->constrained('nutrition_foods')->nullOnDelete();
            $table->date('day');
            $table->string('meal', 12);
            $table->unsignedBigInteger('quantity_milli');
            $table->json('food_snapshot');
            $table->timestamps();
            $table->index(['user_id', 'day']);
        });

        Schema::create('nutrition_water', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('milliliters');
            $table->timestamps();
            $table->index(['user_id', 'day']);
        });

        Schema::create('nutrition_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('effective_on');
            $table->json('targets');
            $table->timestamps();
            $table->unique(['user_id', 'effective_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrition_goals');
        Schema::dropIfExists('nutrition_water');
        Schema::dropIfExists('nutrition_entries');
        Schema::dropIfExists('nutrition_foods');
    }
};
