<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoutineStarters
{
    // Reusable session recipes keep the suggested rows and division structures in one place.
    private const SESSIONS = [
        'Push' => ['banca', 'hombro', 'triceps'],
        'Pull' => ['jalon', 'remo', 'curl'],
        'Legs' => ['sentadilla', 'rumano', 'gemelos'],
        'Torso A' => ['banca', 'remo', 'hombro'],
        'Torso B' => ['inclinado', 'jalon', 'lateral'],
        'Pierna A' => ['sentadilla', 'rumano', 'gemelos'],
        'Pierna B' => ['prensa', 'femoral', 'gemelos'],
        'Pecho y espalda' => ['banca', 'inclinado', 'jalon', 'remo'],
        'Hombros y brazos' => ['hombro', 'lateral', 'curl', 'triceps'],
        'Piernas' => ['prensa', 'femoral', 'gemelos'],
        'Pecho' => ['banca', 'inclinado', 'aperturas'],
        'Espalda' => ['jalon', 'remo', 'remo_polea'],
        'Hombros' => ['hombro', 'lateral', 'face_pull'],
        'Brazos' => ['curl', 'martillo', 'triceps'],
        'Full body A' => ['sentadilla', 'banca', 'remo'],
        'Full body B' => ['rumano', 'hombro', 'jalon'],
        'Full body C' => ['prensa', 'inclinado', 'remo_polea'],
        'Sesión 1' => ['prensa', 'banca', 'remo'],
    ];

    private const DIVISIONS = [
        'PPL' => ['Push', 'Pull', 'Legs'],
        'Torso / Pierna' => ['Torso A', 'Pierna A', 'Torso B', 'Pierna B'],
        'Arnold Split' => ['Pecho y espalda', 'Hombros y brazos', 'Piernas'],
        'Bro Split' => ['Pecho', 'Espalda', 'Piernas', 'Hombros', 'Brazos'],
        'Full body' => ['Full body A', 'Full body B', 'Full body C'],
        'PPL + Upper/Lower' => ['Push', 'Pull', 'Legs', 'Torso B', 'Pierna B'],
        'Personalizada' => ['Sesión 1'],
    ];

    private const EXERCISES = [
        'banca' => ['Press de banca', 'Pecho', 'Barra', 8, 12],
        'inclinado' => ['Press inclinado con mancuernas', 'Pecho', 'Mancuernas', 8, 12],
        'aperturas' => ['Aperturas en máquina', 'Pecho', 'Máquina', 10, 15],
        'hombro' => ['Press militar con mancuernas', 'Hombros', 'Mancuernas', 8, 12],
        'lateral' => ['Elevaciones laterales', 'Hombros', 'Mancuernas', 12, 15],
        'face_pull' => ['Face pull en polea', 'Hombros', 'Polea', 12, 15],
        'triceps' => ['Extensión de tríceps en polea', 'Tríceps', 'Polea', 10, 15],
        'jalon' => ['Jalón al pecho', 'Espalda', 'Polea', 8, 12],
        'remo' => ['Remo con barra', 'Espalda', 'Barra', 8, 12],
        'remo_polea' => ['Remo sentado en polea', 'Espalda', 'Polea', 10, 12],
        'curl' => ['Curl de bíceps con mancuernas', 'Bíceps', 'Mancuernas', 10, 15],
        'martillo' => ['Curl martillo', 'Bíceps', 'Mancuernas', 10, 15],
        'sentadilla' => ['Sentadilla con barra', 'Cuádriceps', 'Barra', 8, 12],
        'rumano' => ['Peso muerto rumano', 'Isquiotibiales', 'Barra', 8, 12],
        'prensa' => ['Prensa de piernas', 'Cuádriceps', 'Máquina', 10, 12],
        'femoral' => ['Curl femoral en máquina', 'Isquiotibiales', 'Máquina', 10, 15],
        'gemelos' => ['Elevaciones de gemelos en máquina', 'Gemelos', 'Máquina', 12, 15],
    ];

    /** @return array<string, list<array{name: string, rows: list<array{key: string, min: int, max: int}>}>> */
    public function choices(): array
    {
        return array_map(fn ($names) => array_values(array_map(fn ($name) => [
            'name' => $name,
            'rows' => array_map(fn ($key) => [
                'key' => $this->key(self::EXERCISES[$key][0]),
                'min' => self::EXERCISES[$key][3],
                'max' => self::EXERCISES[$key][4],
            ], self::SESSIONS[$name]),
        ], $names)), self::DIVISIONS);
    }

    public function import(User $user, string $division): void
    {
        if (! isset(self::DIVISIONS[$division])) {
            throw ValidationException::withMessages(['division' => 'Selecciona una división disponible.']);
        }

        DB::transaction(function () use ($user, $division) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $keys = array_unique(array_merge(...array_map(fn ($session) => self::SESSIONS[$session], self::DIVISIONS[$division])));
            $groups = DB::table('muscle_groups')->pluck('id', 'name');
            $equipment = DB::table('equipment')->pluck('id', 'name');
            foreach ($keys as $key) {
                [$name, $muscle, $gear] = self::EXERCISES[$key];
                $normalized = $this->key($name);
                $existing = DB::table('exercises')->where('user_id', $user->id)->where('normalized_name', $normalized)->first();
                if ($existing) {
                    if ($existing->deleted_at || $existing->is_archived || $existing->tracking_mode !== 'weight_reps') {
                        throw ValidationException::withMessages(['division' => 'Revisa «'.$name.'» en tu catálogo. Debe estar disponible y usar peso y repeticiones.']);
                    }

                    continue;
                }

                $id = DB::table('exercises')->insertGetId([
                    'user_id' => $user->id, 'ulid' => (string) Str::ulid(), 'name' => $name, 'normalized_name' => $normalized,
                    'default_weight_unit' => $user->preferences->preferred_weight_unit ?? 'kg', 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('exercise_muscle_group')->insert(['exercise_id' => $id, 'muscle_group_id' => $groups[$muscle], 'role' => 'primary']);
                DB::table('exercise_equipment')->insert(['exercise_id' => $id, 'equipment_id' => $equipment[$gear]]);
            }
        });
    }

    private function key(string $name): string
    {
        return Str::lower(Str::ascii($name));
    }
}
