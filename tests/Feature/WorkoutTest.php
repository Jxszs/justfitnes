<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function startLog(?int $slot = null): array
{
    return ['operation' => (string) Str::uuid(), 'zone' => 'UTC', 'slot' => $slot];
}
function logCommand(string $action, int $version = 1): array
{
    return ['action' => $action, 'version' => $version, 'operation' => (string) Str::uuid()];
}
function logSet(int $version = 1): array
{
    return logCommand('set', $version) + ['set' => DB::table('workout_sets')->max('id'), 'weight' => '52.125', 'unit' => 'kg', 'reps' => 9, 'distance_unit' => 'km', 'done' => true];
}
beforeEach(function () {
    $this->travelTo('2027-01-04 10:00:00');
    $this->actingAs(User::factory()->create())->post('/exercises', [
        'name' => 'Press', 'primary' => 1, 'equipment' => [1], 'type' => 'strength', 'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg', 'variants' => ['Inclinado'],
    ])->assertSessionHasNoErrors();
    $this->exercise = DB::table('exercises')->value('id');
    $row = ['exercise' => $this->exercise, 'sets' => 2, 'min' => 6, 'max' => 10, 'weight' => 75, 'unit' => 'kg', 'distance_unit' => 'km'];
    $this->post('/routines', ['name' => 'PPL', 'base' => 0, 'split' => 'PPL', 'sessions' => array_map(fn ($name) => ['name' => $name, 'rows' => [$row]], ['Push A', 'Push B'])])->assertSessionHasNoErrors();
    $ids = DB::table('session_templates')->orderBy('id')->pluck('id');
    $this->post('/calendar/weeks', [
        'start' => '2027-01-04', 'zone' => 'UTC', 'count' => 2, 'weeks' => 2, 'scope' => 'new', 'revision' => 0, 'day' => 0,
        'routine' => DB::table('routines')->value('id'), 'mode' => 'weekly_fixed', 'distribution' => 'custom',
        'days' => [[['template' => $ids[0]]], [['template' => $ids[1]]], [], [], [], [], []],
    ])->assertSessionHasNoErrors();
    $this->slot = DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-04')->value('id');
    $this->post('/workouts', startLog($this->slot))->assertSessionHasNoErrors();
    $this->id = DB::table('workout_sessions')->value('id');
    $this->url = '/workouts/'.$this->id;
});
it('starts from the plan once and never marks a target as actual', function () {
    $this->post('/workouts', startLog($this->slot))->assertRedirect($this->url);
    $this->assertDatabaseCount('workout_sessions', 1);
    $this->assertDatabaseCount('workout_sets', 2);
    $this->assertDatabaseHas('workout_sets', ['planned_weight_milli' => 75000, 'actual_weight_milli' => null, 'actual_reps' => null, 'is_completed' => false]);
    $this->get($this->url)->assertInertia(fn (Assert $p) => $p->component('Workout')->has('rows.0.sets', 2)->where('rows.0.name_snapshot', 'Press'));
    $this->post('/workouts', startLog(DB::table('scheduled_sessions')->max('id')))->assertSessionHasErrors('workout');
});
it('acknowledges retries once and rejects stale operations', function () {
    $data = logSet();
    $this->patchJson($this->url, $data)->assertOk()->assertJson(['version' => 2]);
    $this->patchJson($this->url, $data)->assertOk()->assertJson(['version' => 2]);
    $this->patchJson($this->url, logCommand('pause'))->assertConflict();
    $this->assertDatabaseCount('workout_operations', 1);
    $this->assertDatabaseHas('workout_sets', ['actual_weight_milli' => 52125, 'actual_reps' => 9, 'is_completed' => true]);
});
it('saves drafts and validates before explicit confirmation', function () {
    $this->patchJson($this->url, ['done' => false, 'reps' => null] + logSet())->assertOk();
    $this->assertDatabaseHas('workout_sets', ['actual_weight_milli' => 52125, 'is_completed' => false]);
    $this->patchJson($this->url, ['reps' => null] + logSet(2))->assertUnprocessable();
    $this->patchJson($this->url, ['weight' => '1.2334'] + logSet(2))->assertUnprocessable();
    $this->patchJson($this->url, ['weight' => null, 'load' => 'bodyweight', 'side' => 'left'] + logSet(2))->assertOk();
    $this->assertDatabaseHas('workout_sets', ['actual_weight_milli' => null, 'actual_load_type' => 'bodyweight', 'is_unilateral' => true, 'side' => 'left', 'is_completed' => true]);
});
it('excludes elapsed pause time and keeps the local starting date', function () {
    $this->travel(5)->minutes();
    $this->patchJson($this->url, logCommand('pause'))->assertOk();
    $this->travel(10)->days();
    $this->patchJson($this->url, logSet(2))->assertUnprocessable();
    $this->patchJson($this->url, logCommand('resume', 2))->assertOk();
    $this->travel(2)->minutes();
    $this->patchJson($this->url, logCommand('partial', 3))->assertOk();
    $this->assertDatabaseHas('workout_sessions', ['duration_seconds' => 420, 'started_on_local_date' => '2027-01-04', 'status' => 'partial']);
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $this->slot, 'planning_status' => 'partial']);
    $this->patchJson($this->url, logSet(4))->assertUnprocessable();
});
it('allows declaring completion without inventing performed sets', function () {
    $this->patchJson($this->url, logCommand('completed'))->assertOk();
    $this->assertDatabaseMissing('workout_sets', ['is_completed' => true]);
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $this->slot, 'planning_status' => 'completed']);
    $this->post('/workouts', startLog($this->slot))->assertRedirect($this->url);
});
it('discards and releases the appointment for a fresh start', function () {
    $this->patchJson($this->url, logCommand('discarded'))->assertOk();
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $this->slot, 'planning_status' => 'planned']);
    $this->post('/workouts', startLog($this->slot))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('workout_sessions', 2);
});
it('keeps substitutions and extra sets local to this workout', function () {
    $variant = DB::table('exercise_variants')->value('id');
    $row = DB::table('workout_exercises')->value('id');
    $this->patchJson($this->url, logCommand('replace') + ['row' => $row, 'exercise' => $this->exercise, 'variant' => $variant, 'reason' => 'Máquina ocupada'])->assertOk();
    $new = DB::table('workout_exercises')->max('id');
    expect(DB::table('workout_sets')->where('workout_exercise_id', $new)->count())->toBe(2);
    $this->patchJson($this->url, logCommand('more', 2) + ['row' => $new, 'purpose' => 'warmup'])->assertOk();
    $this->assertDatabaseHas('workout_sets', ['workout_exercise_id' => $new, 'is_extra' => true, 'set_purpose' => 'warmup']);
    $this->assertDatabaseHas('workout_exercises', ['id' => $new, 'is_substitution' => true, 'variant_snapshot' => 'Inclinado']);
    $this->assertDatabaseMissing('template_exercises', ['exercise_variant_id' => $variant]);
    $this->assertDatabaseMissing('scheduled_session_exercises', ['exercise_variant_id' => $variant]);
});
it('does not replace an exercise with confirmed sets', function () {
    $this->patchJson($this->url, logSet())->assertOk();
    $this->patchJson($this->url, logCommand('replace', 2) + ['row' => DB::table('workout_exercises')->value('id'), 'exercise' => $this->exercise])->assertUnprocessable();
});
it('preloads the same template but never confuses Push A and B', function () {
    $this->patchJson($this->url, logSet())->assertOk();
    $this->patchJson($this->url, logCommand('completed', 2))->assertOk();
    foreach ([1, 6] as $days) {
        $this->travel($days)->days();
        $slot = DB::table('scheduled_sessions')->where('scheduled_date', today()->toDateString())->value('id');
        $this->post('/workouts', startLog($slot))->assertSessionHasNoErrors();
        $id = DB::table('workout_sessions')->max('id');
        $this->get('/workouts/'.$id)->assertInertia(fn (Assert $p) => $p->where('rows.0.sets.1.is_completed', 0)->where('rows.0.sets.1.actual_reps', null)
            ->where($days === 1 ? 'rows.0.sets.1.previous' : 'rows.0.sets.1.previous.actual_reps', $days === 1 ? null : 9));
    }
});
it('starts free once, tracks time and distance and adds notes', function () {
    $data = startLog();
    $this->post('/workouts', $data)->assertSessionHasNoErrors();
    $this->post('/workouts', $data)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('workout_sessions', 2);
    $id = DB::table('workout_sessions')->max('id');
    $this->post('/exercises', ['name' => 'Correr', 'primary' => 1, 'equipment' => [1], 'type' => 'cardio', 'tracking_mode' => 'distance_duration'])->assertSessionHasNoErrors();
    $this->patchJson('/workouts/'.$id, logCommand('add') + ['exercise' => DB::table('exercises')->max('id')])->assertOk();
    $this->patchJson('/workouts/'.$id, ['seconds' => 900, 'distance' => '2.125'] + logSet(2))->assertOk();
    $this->patchJson('/workouts/'.$id, logCommand('notes', 3) + ['notes' => 'Bien'])->assertOk();
    $this->assertDatabaseHas('workout_sets', ['actual_duration_seconds' => 900, 'actual_distance' => 2.125, 'actual_weight_milli' => null, 'actual_reps' => null]);
});
it('protects sessions and set identifiers across users', function () {
    $payload = logSet();
    $this->actingAs(User::factory()->create())->get($this->url)->assertNotFound();
    $this->post('/workouts', startLog($this->slot))->assertNotFound();
    $this->patchJson($this->url, $payload)->assertNotFound();
    $this->post('/workouts', startLog())->assertSessionHasNoErrors();
    $this->patchJson('/workouts/'.DB::table('workout_sessions')->max('id'), $payload)->assertNotFound();
    auth()->logout();
    $this->post('/workouts', startLog())->assertRedirect('/login');
});

it('rejects cross-workout set edits and unauthorised variants without side effects', function () {
    $other = User::factory()->create();
    $owner = auth()->user();
    $this->actingAs($other)->post('/exercises', ['name' => 'Otro', 'type' => 'strength', 'primary' => 1, 'equipment' => [1], 'tracking_mode' => 'reps', 'variants' => ['Otra']])->assertSessionHasNoErrors();
    $foreign = DB::table('exercise_variants')->where('user_id', $other->id)->value('id');
    $this->actingAs($owner)->patchJson($this->url, logCommand('add') + ['exercise' => $this->exercise, 'variant' => $foreign])->assertNotFound();
    $this->post('/workouts', startLog())->assertSessionHasNoErrors();
    $this->patchJson('/workouts/'.DB::table('workout_sessions')->max('id'), logSet())->assertNotFound();
    $this->assertDatabaseCount('workout_operations', 0);
});
it('keeps original units, per-dumbbell scope and explicit set status', function () {
    $this->patchJson($this->url, ['weight' => '35.007', 'unit' => 'lb', 'scope' => 'per_dumbbell', 'load' => 'assisted', 'failure' => true] + logSet())->assertOk();
    $this->assertDatabaseHas('workout_sets', ['actual_weight_milli' => 35007, 'actual_weight_unit' => 'lb', 'actual_load_scope' => 'per_dumbbell', 'actual_load_type' => 'assisted', 'reached_failure' => true, 'planned_weight_milli' => 75000]);
    $this->patchJson($this->url, ['done' => false] + logSet(2))->assertOk();
    $this->assertDatabaseMissing('workout_sets', ['is_completed' => true]);
});

it('retries the same device operation without duplicating it and rejects stale writes', function () {
    $device = (string) Str::uuid();
    $payload = logSet() + ['device' => $device];
    $this->patchJson($this->url, $payload)->assertOk()->assertJsonPath('version', 2);
    $this->patchJson($this->url, logCommand('notes', 2) + ['notes' => 'Otro dispositivo'])->assertOk();
    $this->patchJson($this->url, $payload)->assertOk()->assertJsonPath('version', 2);
    $this->patchJson($this->url, logSet(2))->assertStatus(409);
    $this->assertDatabaseCount('workout_operations', 2);
    $this->assertDatabaseHas('workout_sessions', ['id' => $this->id, 'version' => 3, 'source_device_id' => $device, 'notes' => 'Otro dispositivo']);
});
it('rejects manipulated identities and invalid device ids', function () {
    $this->patchJson($this->url, logSet() + ['user_id' => 2, 'owner_user_id' => 3, 'device' => 'bad'])->assertJsonValidationErrors(['user_id', 'owner_user_id', 'device']);
    $this->assertDatabaseCount('workout_operations', 0);
});
it('cannot resurrect a trashed or purged workout with an offline series', function () {
    $offline = logSet();
    $this->patchJson($this->url, logCommand('partial'))->assertOk();
    $this->post('/history/'.$this->id, logCommand('trash', 2))->assertSessionHasNoErrors();
    $this->patchJson($this->url, $offline)->assertNotFound();
    $this->post('/history/'.$this->id, logCommand('purge', 3) + ['confirm' => true])->assertSessionHasNoErrors();
    $this->patchJson($this->url, $offline)->assertNotFound();
    $this->assertDatabaseCount('workout_sessions', 0);
});

it('does not count the time waiting for connectivity after finishing', function () {
    $this->travel(25)->minutes();
    $finish = now();
    $this->travel(2)->hours();
    $this->patchJson($this->url, logCommand('completed') + ['ended_at' => $finish->getTimestamp()])->assertOk();
    $this->assertDatabaseHas('workout_sessions', ['id' => $this->id, 'duration_seconds' => 1500, 'finished_at' => $finish->toDateTimeString()]);
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $this->slot, 'completed_at' => $finish->toDateTimeString()]);
});

it('shows dated routine slots and confirmed peaks only for the matching template and owner', function () {
    $this->patchJson($this->url, logSet())->assertOk();
    $this->get('/routines')->assertInertia(fn (Assert $p) => $p->where('plans.0.versions.0.calendar.2027-01-04', [0])->where('plans.0.versions.0.calendar.2027-01-05', [1])->has('plans.0.versions.0.loads', 0));
    $this->patchJson($this->url, logCommand('partial', 2))->assertOk();
    $this->get('/routines')->assertInertia(fn (Assert $p) => $p->has('plans.0.versions.0.loads', 1)->where('plans.0.versions.0.loads.0:0.points.0.kg', 52.125)->missing('plans.0.versions.0.loads.1:0'));
    DB::table('workout_sets')->update(['actual_weight_unit' => 'lb', 'actual_weight_milli' => 100000, 'is_completed' => true]);
    $this->get('/routines')->assertInertia(fn (Assert $p) => $p->has('plans.0.versions.0.loads.0:0.points', 1)->where('plans.0.versions.0.loads.0:0.points.0.kg', 45.359));
    $this->actingAs(User::factory()->create())->get('/routines')->assertInertia(fn (Assert $p) => $p->has('plans', 0));
});
