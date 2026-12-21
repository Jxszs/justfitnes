<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublishRoutine
{
    /** @param array<string,mixed> $data */
    public function handle(int $owner, ?int $id, array $data, string $today): void
    {
        DB::transaction(function () use ($owner, $id, $data, $today) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->first();
            $plan = null;
            $source = null;
            $number = 0;
            if ($id !== null) {
                $plan = DB::table('routines')->where('user_id', $owner)->whereNull('deleted_at')->where('id', $id)->first();
                abort_if($plan === null, 404);
                abort_unless(in_array($plan->status, ['active', 'draft'], true), 409);
                $versions = DB::table('routine_versions')->where('routine_id', $id);
                $number = (int) $versions->max('version_number');
                $source = (clone $versions)->where('version_number', $data['source'] ?? $number)->value('id');
                if (! $source || (int) $data['base'] !== $number) {
                    throw ValidationException::withMessages(['base' => 'La rutina cambió. Recarga la página antes de editar.']);
                }
                $versions->where('status', 'published')->update(['status' => 'historical', 'updated_at' => now()]);
            }
            unset($data['source'],$data['base']);
            $active = $plan?->status === 'active';
            $data['auto_activate'] = ! $active && ! empty($data['auto_activate']);
            if ($data['auto_activate'] && (empty($data['starts_on']) || (! empty($data['ends_on']) && $data['ends_on'] < $today))) {
                throw ValidationException::withMessages(['starts_on' => 'Indica una fecha de inicio y un período vigente para programar la activación.']);
            }
            if ($active && ((! empty($data['starts_on']) && $data['starts_on'] > $today) || (! empty($data['ends_on']) && $data['ends_on'] < $today))) {
                throw ValidationException::withMessages(['starts_on' => 'El período de una rutina activa debe incluir hoy.']);
            }
            $catalog = DB::table('exercises')->where('user_id', $owner)->whereNull('deleted_at')->where('is_archived', false)->get()->keyBy('id');
            $variants = DB::table('exercise_variants')->where('user_id', $owner)->whereNull('deleted_at')->get()->keyBy('id');
            if ($active && ! array_filter($data['sessions'], fn ($s) => empty($s['archived']))) {
                throw ValidationException::withMessages(['sessions' => 'Mantén al menos una sesión sin archivar.']);
            }
            $count = 0;
            foreach ($data['sessions'] as $i => $session) {
                if ($active && empty($session['archived']) && ! $session['rows']) {
                    throw ValidationException::withMessages(['sessions' => 'Una sesión activa necesita al menos un ejercicio.']);
                }
                foreach ($session['rows'] as $j => $row) {
                    $exercise = $catalog->get($row['exercise']);
                    $variant = $variants->get($row['variant'] ?? 0);
                    if (! $exercise || (isset($row['variant']) && $variant?->exercise_id !== $exercise->id)) {
                        throw ValidationException::withMessages(['sessions' => 'El ejercicio o su variante no está disponible. Selecciona otro.']);
                    }
                    $count += $row['sets'];
                    if ($count > 1000) {
                        throw ValidationException::withMessages(['sessions' => 'Máximo de 1000 series por rutina.']);
                    }
                    foreach (['min' => 'reps', 'max' => 'reps', 'weight' => 'weight', 'seconds' => 'duration', 'distance' => 'distance'] as $field => $metric) {
                        if (! $exercise->{'supports_'.$metric}) {
                            $row[$field] = null;
                        }
                    }
                    $data['sessions'][$i]['rows'][$j] = $row + [
                        'label' => $exercise->name, 'variant_name' => $variant?->name, 'mode' => $exercise->tracking_mode,
                    ];
                }
            }
            $base = ['user_id' => $owner, 'created_at' => now(), 'updated_at' => now()];
            $split = DB::table('training_splits')->where('user_id', $owner)->where('name', $data['split'])->whereNull('deleted_at')->value('id')
            ?? DB::table('training_splits')->insertGetId($base + ['name' => $data['split'], 'ulid' => (string) Str::ulid()]);
            $attributes = [
                'auto_activate' => $data['auto_activate'], 'name' => $data['name'], 'goal' => $data['goal'] ?? null, 'training_split_id' => $split,
                'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null, 'updated_at' => now(),
            ];
            if ($id === null) {
                $id = DB::table('routines')->insertGetId($attributes + $base + ['ulid' => (string) Str::ulid()]);
            } else {
                DB::table('routines')->where('id', $id)->update($attributes);
            }
            $version = DB::table('routine_versions')->insertGetId($base + [
                'ulid' => (string) Str::ulid(), 'routine_id' => $id, 'created_by_user_id' => $owner,
                'version_number' => $number + 1, 'source_version_id' => $source, 'published_at' => now(),
                'snapshot' => json_encode($data, JSON_THROW_ON_ERROR),
            ]);
            foreach ($data['sessions'] as $i => $session) {
                $template = DB::table('session_templates')->insertGetId($base + [
                    'ulid' => (string) Str::ulid(), 'routine_version_id' => $version, 'order_index' => $i + 1,
                    'name' => $session['name'], 'slug' => Str::slug($session['name']),
                    'is_archived' => $session['archived'] ?? false, 'estimated_duration_min' => $session['minutes'] ?? null, 'notes' => $session['notes'] ?? null,
                ]);
                foreach ($session['rows'] as $j => $row) {
                    $targets = [
                        'target_reps_min' => $row['min'] ?? null, 'target_reps_max' => $row['max'] ?? $row['min'] ?? null,
                        'target_weight_milli' => isset($row['weight']) ? (int) round($row['weight'] * 1000) : null,
                        'target_weight_unit' => isset($row['weight']) ? $row['unit'] : null,
                        'target_duration_seconds' => $row['seconds'] ?? null, 'rest_seconds' => $row['rest'] ?? null,
                    ];
                    $entry = DB::table('template_exercises')->insertGetId($base + $targets + [
                        'ulid' => (string) Str::ulid(), 'session_template_id' => $template, 'order_index' => $j + 1,
                        'exercise_id' => $row['exercise'], 'exercise_variant_id' => $row['variant'] ?? null,
                        'target_sets_count' => $row['sets'], 'notes' => $row['notes'] ?? null, 'is_optional' => $row['optional'] ?? false,
                    ]);
                    $sets = [];
                    for ($n = 1; $n <= $row['sets']; $n++) {
                        $sets[] = $base + $targets + [
                            'ulid' => (string) Str::ulid(), 'template_exercise_id' => $entry, 'set_number' => $n,
                            'measurement_type' => $row['mode'], 'target_distance_value' => $row['distance'] ?? null,
                            'target_distance_unit' => isset($row['distance']) ? $row['distance_unit'] : null,
                        ];
                    }
                    DB::table('template_sets')->insert($sets);
                }
            }
        });
    }
}
