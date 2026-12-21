<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_profiles', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('display_name', 100)->nullable();
            $table->unsignedSmallInteger('birth_year')->nullable();
            $table->string('sex', 20)->nullable();
            $table->decimal('height_cm', 5, 2)->nullable();
            $table->text('bio')->nullable();
            $table->timestamps();
        });
        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('timezone', 64)->default('UTC');
            $table->string('locale', 10)->default('es');
            $table->unsignedTinyInteger('week_starts_on')->default(1);
            $table->string('preferred_weight_unit', 10)->default('kg');
            $table->string('preferred_distance_unit', 10)->default('km');
            $table->string('preferred_body_weight_unit', 10)->default('kg');
            $table->boolean('show_seconds')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_preferences');
        Schema::dropIfExists('user_profiles');
    }
};
