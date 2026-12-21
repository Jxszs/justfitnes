<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['muscle_groups' => ['Pecho', 'Espalda', 'Hombros', 'Bíceps', 'Tríceps', 'Antebrazos', 'Cuádriceps', 'Isquiotibiales', 'Glúteos', 'Gemelos', 'Abdomen', 'Aductores', 'Cuerpo completo'], 'equipment' => ['Barra', 'Mancuernas', 'Máquina', 'Polea', 'Banco', 'Bandas', 'Peso corporal', 'Barra de dominadas', 'Kettlebell', 'Bicicleta', 'Cinta', 'Otro']] as $table => $names) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                if ($table === 'equipment') {
                    $t->ulid()->unique();
                } else {
                    $t->foreignId('parent_id')->nullable()->constrained('muscle_groups')->nullOnDelete();
                }
                $t->string('slug')->unique();
                $t->string('name');
                $t->timestamps();
            });
            foreach ($names as $name) {
                $data = ['slug' => Str::slug($name), 'name' => $name, 'created_at' => now(), 'updated_at' => now()];
                if ($table === 'equipment') {
                    $data['ulid'] = (string) Str::ulid();
                }
                DB::table($table)->insert($data);
            }
        }
        Schema::create('exercises', function (Blueprint $t) {
            $t->id();
            $t->ulid()->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('normalized_name');
            $t->unique(['user_id', 'normalized_name']);
            $t->string('type')->default('strength');
            $t->string('tracking_mode')->default('weight_reps');
            $t->string('default_weight_unit')->nullable();
            foreach (['weight', 'reps', 'duration', 'distance'] as $metric) {
                $t->boolean('supports_'.$metric)->default(in_array($metric, ['weight', 'reps']));
            }
            $t->boolean('is_unilateral')->default(false);
            $t->boolean('is_bodyweight')->default(false);
            $t->text('notes')->nullable();
            $t->boolean('is_archived')->default(false);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['id', 'user_id']);
            $t->index(['user_id', 'is_archived']);
        });
        Schema::create('exercise_variants', function (Blueprint $t) {
            $t->id();
            $t->ulid()->unique();
            $t->foreignId('user_id');
            $t->foreignId('exercise_id');
            $t->foreign(['exercise_id', 'user_id'])->references(['id', 'user_id'])->on('exercises')->cascadeOnDelete();
            $t->string('name');
            $t->string('normalized_name');
            $t->unique(['exercise_id', 'normalized_name']);
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        foreach (['muscle_group' => 'muscle_groups', 'equipment' => 'equipment'] as $key => $target) {
            Schema::create('exercise_'.$key, function (Blueprint $t) use ($key, $target) {
                $t->foreignId('exercise_id')->constrained()->cascadeOnDelete();
                $t->foreignId($key.'_id')->constrained($target);
                if ($key === 'muscle_group') {
                    $t->string('role')->default('primary');
                }
                $t->primary(['exercise_id', $key.'_id']);
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['exercise_equipment', 'exercise_muscle_group', 'exercise_variants', 'exercises', 'equipment', 'muscle_groups'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
