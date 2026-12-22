<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @return list<array<string,mixed>> */
    private function sections(): array
    {
        $json = file_get_contents(database_path('data/anatomy-v1.json'));
        if ($json === false) {
            throw new RuntimeException('No se pudo leer el diccionario anatómico.');
        }
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($data) || ! array_is_list($data) || empty($data)) {
            throw new RuntimeException('El diccionario anatómico no contiene secciones.');
        }

        return $data;
    }

    public function up(): void
    {
        $sections = $this->sections();
        Schema::create('anatomy_sections', function (Blueprint $t) {
            $t->foreignId('muscle_group_id')->primary()->constrained();
            $t->string('source');
            $t->string('keywords');
            $t->boolean('created_group');
        });
        Schema::create('exercise_anatomy', function (Blueprint $t) {
            $t->foreignId('exercise_id')->constrained()->cascadeOnDelete();
            $t->foreignId('anatomy_node_id')->constrained();
            $t->primary(['exercise_id', 'anatomy_node_id'], 'exercise_anatomy_key');
        });
        DB::transaction(function () use ($sections) {
            $stamp = ['created_at' => now(), 'updated_at' => now()];
            foreach ($sections as $section) {
                $slug = Str::slug($section['name']);
                $existing = DB::table('muscle_groups')->where('slug', $slug)->value('id');
                $group = $existing ?? DB::table('muscle_groups')->insertGetId(['name' => $section['name'], 'slug' => $slug] + $stamp);
                DB::table('anatomy_sections')->insert(['muscle_group_id' => $group, 'source' => $section['source'], 'keywords' => $section['keywords'], 'created_group' => $existing === null]);
                $base = ['muscle_group_id' => $group, 'map_zone' => $section['zone']] + $stamp;
                foreach ($section['muscles'] as $muscle) {
                    $key = Str::slug($muscle['name']);
                    $parent = DB::table('anatomy_nodes')->insertGetId(['name' => $muscle['name'], 'slug' => $key, 'level' => 'muscle'] + $base);
                    foreach ($muscle['parts'] as $name) {
                        DB::table('anatomy_nodes')->insert(['name' => $name, 'slug' => $key.'-'.Str::slug($name), 'level' => 'region', 'parent_id' => $parent] + $base);
                    }
                }
            }
        });
    }

    public function down(): void
    {
        if (DB::table('exercise_anatomy')->exists() || DB::table('library_muscles')->exists()) {
            throw new RuntimeException('Hay fichas vinculadas al diccionario. Conserva sus asociaciones antes de revertir.');
        }
        $added = DB::table('anatomy_sections')->where('created_group', true)->pluck('muscle_group_id');
        if (DB::table('exercise_muscle_group')->whereIn('muscle_group_id', $added)->exists()) {
            throw new RuntimeException('Hay ejercicios vinculados a grupos nuevos.');
        }
        $slugs = [];
        foreach ($this->sections() as $section) {
            foreach ($section['muscles'] as $muscle) {
                $key = Str::slug($muscle['name']);
                $slugs[] = $key;
                foreach ($muscle['parts'] as $part) {
                    $slugs[] = $key.'-'.Str::slug($part);
                }
            }
        }
        DB::table('anatomy_nodes')->whereIn('slug', $slugs)->where('level', 'region')->delete();
        DB::table('anatomy_nodes')->whereIn('slug', $slugs)->where('level', 'muscle')->delete();
        Schema::dropIfExists('exercise_anatomy');
        Schema::dropIfExists('anatomy_sections');
        DB::table('muscle_groups')->whereIn('id', $added)->delete();
    }
};
