<?php

namespace App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ScheduleWeek
{
    /** @return Collection<int,\stdClass> */
    public function templates(int $owner): Collection
    {
        return DB::table('session_templates as t')
            ->join('routine_versions as v', 'v.id', '=', 't.routine_version_id')
            ->join('routines as r', 'r.id', '=', 'v.routine_id')
            ->where('r.user_id', $owner)->where('v.user_id', $owner)->where('t.user_id', $owner)
            ->whereNull('r.deleted_at')->whereNull('v.deleted_at')->whereNull('t.deleted_at')
            ->whereIn('r.status', ['active', 'draft'])->where('v.status', 'published')->where('t.is_archived', false)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('template_exercises')->whereColumn('session_template_id', 't.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('template_exercises as x')
                ->join('exercises as e', 'e.id', '=', 'x.exercise_id')->leftJoin('exercise_variants as a', 'a.id', '=', 'x.exercise_variant_id')
                ->whereColumn('x.session_template_id', 't.id')->where(fn ($bad) => $bad->where('e.is_archived', true)->orWhereNotNull('e.deleted_at')->orWhereNotNull('a.deleted_at')))
            ->orderByDesc('r.is_main')->orderBy('r.id')->orderBy('t.order_index')
            ->get(['t.id', 't.name', 't.order_index', 't.estimated_duration_min', 'v.id as version', 'v.version_number', 'r.name as routine', 'r.id as routine_id', 'r.starts_on', 'r.ends_on', 'r.is_main'])->keyBy('id');
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['days' => $message]);
    }

    /** @return array<string,mixed> */
    private function identity(int $owner): array
    {
        return ['user_id' => $owner, 'ulid' => (string) Str::ulid(), 'created_at' => now(), 'updated_at' => now()];
    }

    /** @param array<string,mixed> $data */
    public function handle(int $owner, CarbonImmutable $start, string $today, array $data): void
    {
        DB::transaction(function () use ($owner, $start, $today, $data) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->first();
            $templates = $this->templates($owner);
            $scope = $data['scope'];
            $days = $data['days'];
            $creating = $scope === 'new';
            $plans = DB::table('weekly_plans')->where('user_id', $owner)->whereNull('deleted_at');
            $base = (int) $data['routine'];
            $sequence = $templates->where('routine_id', $base)->values();
            $startDate = $start->toDateString();
            $count = count(array_filter($days));
            if ($creating) {
                $first = $sequence->first();
                if (! $first || $count !== (int) $data['count']) {
                    $this->reject('Selecciona una rutina disponible y completa la cantidad de días indicada.');
                }
                $end = $start->addDays(7 * $data['weeks'] - 1)->toDateString();
                if ($plans->where('week_start_date', '<=', $end)->where('week_end_date', '>=', $startDate)->exists()) {
                    $this->reject('El período incluye una semana ya guardada. Reduce el período o edita esa semana.');
                }
                $period = DB::table('training_periods')->insertGetId($this->identity($owner) + [
                    'routine_id' => $base, 'routine_version_id' => $first->version, 'name' => $first->routine,
                    'planning_mode' => $data['mode'], 'distribution' => $data['distribution'], 'training_days' => $count,
                    'starts_on' => $startDate, 'ends_on' => $end, 'is_main' => $first->is_main, 'activated_at' => now(),
                ]);
                $weeks = (int) $data['weeks'];
                $usual = $count;
            } else {
                $selected = (clone $plans)->where('week_start_date', $startDate)->first();
                abort_if(! $selected, 404);
                $period = $selected->training_period_id;
                $meta = DB::table('training_periods')->where('user_id', $owner)->where('id', $period)->first();
                abort_if(! $meta, 404);
                $base = $meta->routine_id;
                $usual = $meta->training_days;
                $plans->where('training_period_id', $period);
                if ((int) (clone $plans)->sum('revision') !== (int) $data['revision']) {
                    $this->reject('El plan cambió en otra pestaña. Recarga la semana antes de continuar.');
                }
                $weeks = $scope === 'remaining' ? $plans->where('week_start_date', '>=', $startDate)->count() : 1;
            }
            $versions = DB::table('routine_versions')->where('user_id', $owner)->whereIn('id', $templates->pluck('version'))->pluck('snapshot', 'id');
            $exercises = DB::table('template_exercises')->where('user_id', $owner)->whereIn('session_template_id', $templates->keys())->orderBy('order_index')->get()->groupBy('session_template_id');
            $cursor = 0;
            for ($i = 0; $i < $weeks; $i++) {
                $weekStart = $start->addWeeks($i);
                if ($creating) {
                    $weekId = DB::table('weekly_plans')->insertGetId($this->identity($owner) + [
                        'training_period_id' => $period, 'week_start_date' => $weekStart->toDateString(), 'week_end_date' => $weekStart->addDays(6)->toDateString(),
                    ]);
                } else {
                    $week = (clone $plans)->where('week_start_date', $weekStart->toDateString())->first();
                    if (! $week || $week->is_locked) {
                        $this->reject('No se puede editar una semana bloqueada.');
                    }
                    $weekId = $week->id;
                }
                $current = DB::table('scheduled_sessions')->where('weekly_plan_id', $weekId)->whereNull('deleted_at')->orderBy('order_index')->get()->groupBy('scheduled_date');
                if ($data['distribution'] === 'restart') {
                    $cursor = 0;
                }
                foreach ($days as $offset => $rows) {
                    if (! $creating && $scope !== 'week' && $offset !== (int) $data['day']) {
                        continue;
                    }
                    $date = $weekStart->addDays($offset)->toDateString();
                    $previous = $current->get($date, collect());
                    $before = $previous->map(fn ($s) => [(int) $s->session_template_id, substr((string) $s->scheduled_time, 0, 5)])->all();
                    $after = [];
                    foreach ($rows as $row) {
                        $id = (int) $row['template'];
                        if ($creating && $data['distribution'] !== 'custom') {
                            $expected = $sequence[$cursor++ % $sequence->count()]->id;
                            if (! $i && $id !== $expected) {
                                $this->reject('La distribución cambió. Vuelve a generar la propuesta.');
                            }
                            $id = $expected;
                        }
                        $after[] = [$id, $row['time'] ?? ''];
                    }
                    if ($before === $after) {
                        continue;
                    }
                    if ($date < $today || $previous->contains(fn ($s) => $s->is_recovery_slot || ! in_array($s->planning_status, ['planned', 'rescheduled'], true) || $s->completed_at !== null)) {
                        $this->reject('No se pueden modificar días pasados, recuperaciones ni sesiones ya registradas.');
                    }
                    // Keep the original snapshot and identity when only the time or order changes.
                    foreach ($after as $order => [$id, $time]) {
                        $key = $previous->search(fn ($slot) => (int) $slot->session_template_id === $id);
                        if ($key !== false) {
                            $existing = $previous->pull($key);
                            DB::table('scheduled_sessions')->where('id', $existing->id)->update([
                                'scheduled_time' => $time ?: null, 'order_index' => $order + 1, 'updated_at' => now(),
                            ]);

                            continue;
                        }
                        $t = $templates->get($id);
                        if (! $t || ($t->starts_on && $date < $t->starts_on) || ($t->ends_on && $date > $t->ends_on)) {
                            $this->reject('Hay una sesión no disponible o fuera de las fechas de su rutina el '.$date.'.');
                        }
                        if ($creating && $data['mode'] === 'weekly_fixed' && $t->routine_id !== $base) {
                            $this->reject('Usa el modo híbrido para combinar rutinas.');
                        }
                        $snapshot = json_decode($versions[$t->version], true, 512, JSON_THROW_ON_ERROR)['sessions'][$t->order_index - 1];
                        $snapshot['routine'] = $t->routine;
                        $snapshot['version'] = $t->version_number;
                        $session = DB::table('scheduled_sessions')->insertGetId($this->identity($owner) + [
                            'training_period_id' => $period, 'weekly_plan_id' => $weekId, 'routine_version_id' => $t->version, 'session_template_id' => $t->id,
                            'original_scheduled_date' => $date, 'scheduled_date' => $date, 'scheduled_time' => $time ?: null,
                            'order_index' => $order + 1, 'duration_estimate_min' => $t->estimated_duration_min, 'notes' => $snapshot['notes'] ?? null,
                            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                        ]);
                        $records = [];
                        foreach ($exercises[$id] as $exercise) {
                            $fields = (array) $exercise;
                            unset($fields['id'],$fields['session_template_id'],$fields['deleted_at']);
                            $records[] = $this->identity($owner) + ['scheduled_session_id' => $session, 'source_template_exercise_id' => $exercise->id,
                                'applies_from_date' => $date, 'applies_to_date' => $date,
                                'change_scope' => match ($scope) {
                                    'day' => 'only_this_day','week' => 'only_this_week',default => 'rest_plan'
                                }] + $fields;
                        }
                        foreach (array_chunk($records, 25) as $chunk) {
                            DB::table('scheduled_session_exercises')->insert($chunk);
                        }
                    }
                    if ($previous->isNotEmpty()) {
                        $removed = ['deleted_at' => now(), 'updated_at' => now()];
                        DB::table('scheduled_session_exercises')->whereIn('scheduled_session_id', $previous->pluck('id'))->update($removed);
                        DB::table('scheduled_sessions')->whereIn('id', $previous->pluck('id'))->update($removed);
                    }
                }
                $actual = DB::table('scheduled_sessions as s')->join('routine_versions as v', 'v.id', '=', 's.routine_version_id')
                    ->where('s.weekly_plan_id', $weekId)->where('s.is_extraordinary', false)->whereNull('s.deleted_at')->get(['s.scheduled_date', 'v.routine_id']);
                $advanced = DB::table('reschedule_events')->where('user_id', $owner)->where('event_type', 'advance')->whereBetween('before_date', [$weekStart->toDateString(), $weekStart->addDays(6)->toDateString()])->pluck('before_date');
                $reason = $actual->pluck('scheduled_date')->merge($advanced)->unique()->count() < $usual ? 'reduced_days' : ($actual->contains(fn ($s) => $s->routine_id !== $base) ? 'mixed_routines' : null);
                DB::table('weekly_plans')->where('id', $weekId)->update([
                    'week_kind' => $reason ? 'adapted' : 'habitual', 'adaptation_reason' => $reason,
                    'revision' => DB::raw('revision + 1'), 'updated_at' => now(),
                ]);
            }
        });
    }
}
