<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function historyChange(string $action, int $version = 2): array
{
    return ['version' => $version, 'action' => $action, 'operation' => (string) Str::uuid()];
}
function historyStart(?int $slot): array
{
    return ['slot' => $slot, 'zone' => 'UTC', 'operation' => (string) Str::uuid()];
}
function historySetPayload(): array
{
    return ['set' => DB::table('workout_sets')->value('id'), 'unit' => 'kg', 'weight' => '42.125', 'distance_unit' => 'km', 'reps' => 8, 'done' => true, 'purpose' => 'work'];
}
beforeEach(function () {
    $this->travelTo('2027-01-04 10:00:00');
    $this->actingAs(User::factory()->create())->post('/exercises', [
        'name' => 'Press', 'primary' => 1, 'equipment' => [1], 'type' => 'strength', 'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg', 'variants' => ['Inclinado'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->exercise = DB::table('exercises')->value('id');
    $row = ['exercise' => $this->exercise, 'sets' => 2, 'min' => 8, 'weight' => 50, 'unit' => 'kg', 'distance_unit' => 'km'];
    $this->post('/routines', ['name' => 'PPL', 'base' => 0, 'split' => 'PPL', 'sessions' => [['name' => 'Push', 'rows' => [$row]]]])->assertRedirect()->assertSessionHasNoErrors();
    $template = DB::table('session_templates')->value('id');
    $this->post('/calendar/weeks', [
        'start' => '2027-01-04', 'zone' => 'UTC', 'count' => 2, 'weeks' => 1, 'scope' => 'new', 'revision' => 0, 'day' => 0,
        'routine' => DB::table('routines')->value('id'), 'mode' => 'weekly_fixed', 'distribution' => 'custom',
        'days' => [[['template' => $template]], [['template' => $template]], [], [], [], [], []],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->slot = DB::table('scheduled_sessions')->min('id');
    $this->post('/workouts', historyStart($this->slot))->assertRedirect()->assertSessionHasNoErrors();
    $this->id = DB::table('workout_sessions')->value('id');
    $this->url = '/history/'.$this->id;
    $this->patchJson('/workouts/'.$this->id, ['action' => 'completed', 'operation' => (string) Str::uuid(), 'version' => 1])->assertOk();
});
it('captures original values, recalculates volume, and rejects stale edits', function () {
    $input = historyChange('set') + historySetPayload();
    $this->post($this->url, $input)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->url, $input)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->url, historyChange('trash'))->assertSessionHasErrors('history');
    $this->assertDatabaseCount('workout_revisions', 1);
    $revision = DB::table('workout_revisions')->value('id');
    $this->get('/history?workout='.$this->id.'&revision='.$revision)->assertInertia(fn (Assert $p) => $p->component('History')->where('compare.before.rows.0.sets.0.actual_reps', null)->where('compare.after.rows.0.sets.0.actual_reps', 8)->where('stats.records.0.weight', 42.125)->where('stats.volume', 337)->where('stats.count', 1));
    $this->assertDatabaseHas('attendance_records', ['has_detail' => true, 'attendance_status' => 'present']);
    $this->post($this->url, historyChange('set', 3) + ['purpose' => 'warmup'] + historySetPayload())->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/history')->assertInertia(fn (Assert $p) => $p->where('stats.volume', 0)->has('stats.records', 0));
});
it('corrects old dates and completion while preserving the appointment', function () {
    $payload = historyChange('info') + ['date' => '2017-05-03', 'name' => 'Sesión antigua', 'status' => 'partial', 'notes' => 'Nueva nota'];
    $this->post($this->url, ['date' => '2035-01-01'] + $payload)->assertSessionHasErrors('history');
    $this->post($this->url, $payload)->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseHas('workout_sessions', ['started_on_local_date' => '2017-05-03', 'status' => 'partial', 'notes' => 'Nueva nota']);
    $this->assertDatabaseHas('attendance_records', ['recorded_for_date' => '2017-05-03', 'declared_completion' => 'partial']);
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $this->slot, 'scheduled_date' => '2027-01-04', 'planning_status' => 'partial']);
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('metrics.onDate', 0)->where('metrics.fulfilled', 1));
});
it('adds and removes sets and exercises independently of the routine', function () {
    $row = DB::table('workout_exercises')->value('id');
    $this->post($this->url, historyChange('exercise') + ['row' => $row, 'exercise' => $this->exercise, 'variant' => DB::table('exercise_variants')->value('id')])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseHas('workout_exercises', ['variant_snapshot' => 'Inclinado']);
    $this->post($this->url, historyChange('more', 3) + ['row' => $row])->assertRedirect()->assertSessionHasNoErrors();
    $set = DB::table('workout_sets')->max('id');
    $this->post($this->url, historyChange('remove_set', 4) + ['set' => $set, 'row' => $row])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertSoftDeleted('workout_sets', ['id' => $set]);
    $this->post($this->url, historyChange('add', 5) + ['exercise' => $this->exercise])->assertRedirect()->assertSessionHasNoErrors();
    $extra = DB::table('workout_exercises')->max('id');
    $this->post($this->url, historyChange('remove_exercise', 6) + ['row' => $extra])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertSoftDeleted('workout_exercises', ['id' => $extra]);
    $this->assertDatabaseCount('template_exercises', 1);
    $this->assertDatabaseCount('template_sets', 2);
    $this->assertDatabaseCount('workout_revisions', 5);
});
it('hides trashed sessions and restores their attendance and records', function () {
    $this->post($this->url, historyChange('set') + historySetPayload())->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->url, historyChange('trash', 3))->assertRedirect()->assertSessionHasNoErrors();
    $this->assertSoftDeleted('workout_sessions', ['id' => $this->id]);
    $this->get('/workouts/'.$this->id)->assertNotFound();
    $this->get('/history')->assertInertia(fn (Assert $p) => $p->where('stats.count', 0)->has('stats.records', 0));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('metrics.fulfilled', 0));
    $this->post($this->url, historyChange('restore', 4))->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseHas('workout_sessions', ['deleted_at' => null, 'purge_after_at' => null]);
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('metrics.fulfilled', 1));
    $this->get('/history')->assertInertia(fn (Assert $p) => $p->where('stats.count', 1)->where('stats.volume', 337));
});
it('protects a replacement attendance and restores as free only on request', function () {
    $this->post($this->url, historyChange('trash'))->assertRedirect()->assertSessionHasNoErrors();
    $this->post('/calendar/'.$this->slot.'/attendance', ['date' => '2027-01-04', 'action' => 'absent', 'zone' => 'UTC'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->url, historyChange('restore', 3))->assertSessionHasErrors('history');
    $this->post($this->url, historyChange('restore', 3) + ['as_free' => true])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseHas('workout_sessions', ['scheduled_session_id' => null, 'deleted_at' => null]);
    $this->assertDatabaseHas('attendance_records', ['scheduled_session_id' => $this->slot, 'attendance_status' => 'absent']);
});
it('requires explicit purge confirmation and removes all personal snapshots', function () {
    $this->post($this->url, historyChange('purge') + ['confirm' => true])->assertSessionHasErrors('history');
    $this->post($this->url, historyChange('trash'))->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->url, historyChange('purge', 3))->assertSessionHasErrors('confirm');
    $this->post($this->url, historyChange('purge', 3) + ['confirm' => false])->assertSessionHasErrors('confirm');
    $this->post($this->url, historyChange('purge', 3) + ['confirm' => true])->assertRedirect()->assertSessionHasNoErrors();
    foreach (['workout_sessions', 'workout_exercises', 'workout_sets', 'workout_operations', 'workout_revisions', 'attendance_records'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
    $this->assertDatabaseCount('routines', 1);
    $this->assertDatabaseCount('exercises', 1);
    $this->post($this->url, historyChange('restore', 3))->assertNotFound();
});
it('purges expired entries only after thirty days', function () {
    $this->post($this->url, historyChange('trash'));
    $this->travel(29)->days();
    $this->artisan('workouts:purge-expired')->assertSuccessful();
    $this->assertDatabaseCount('workout_sessions', 1);
    $this->travel(1)->days();
    $this->artisan('workouts:purge-expired')->assertSuccessful();
    $this->assertDatabaseCount('workout_sessions', 0);
    $this->assertDatabaseCount('workout_revisions', 0);
});
it('corrects manual absence without inventing sets', function () {
    $this->travel(1)->days();
    $second = DB::table('scheduled_sessions')->max('id');
    $this->post('/calendar/'.$second.'/attendance', ['date' => '2027-01-05', 'action' => 'absent', 'zone' => 'UTC'])->assertRedirect()->assertSessionHasNoErrors();
    $manual = DB::table('attendance_records')->max('id');
    $this->post('/history/'.$manual, historyChange('attendance', 1) + ['attendance' => 'partial'])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseHas('attendance_records', ['id' => $manual, 'attendance_status' => 'present_no_detail', 'declared_completion' => 'partial', 'has_detail' => false]);
    $this->assertDatabaseCount('workout_sessions', 1);
    $this->get('/history?manual='.$manual)->assertInertia(fn (Assert $p) => $p->has('revisions', 1)->where('chosen.declared_completion', 'partial')->where('stats.streak', 2));
});
it('never exposes another users entries, operations or audit trail', function () {
    $this->actingAs(User::factory()->create())->get('/history')->assertInertia(fn (Assert $p) => $p->has('logs', 0)->has('manuals', 0));
    $this->get('/history?workout='.$this->id)->assertNotFound();
    $this->post($this->url, historyChange('trash'))->assertNotFound();
    auth()->logout();
    $this->get('/history')->assertRedirect('/login');
});

it('keeps the original absence through trash, restore and purge of a recovery', function () {
    $this->travel(1)->days();
    $slot = DB::table('scheduled_sessions')->max('id');
    $url = '/calendar/'.$slot.'/attendance';
    $data = ['zone' => 'UTC', 'date' => '2027-01-05'];
    $this->post($url, $data + ['action' => 'absent'])->assertSessionHasNoErrors();
    $this->post($url, $data + ['action' => 'book', 'destination' => '2027-01-06'])->assertSessionHasNoErrors();
    $this->travel(1)->days();
    $this->post('/workouts', historyStart(DB::table('scheduled_sessions')->max('id')))->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->max('id');
    $this->patchJson('/workouts/'.$id, ['action' => 'partial', 'version' => 1, 'operation' => (string) Str::uuid()])->assertOk();
    foreach (['trash', 'restore', 'trash', 'purge'] as $i => $action) {
        $this->post('/history/'.$id, historyChange($action, 2 + $i) + ['confirm' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendance_records', ['scheduled_session_id' => $slot, 'attendance_status' => $action === 'restore' ? 'recovered' : 'absent']);
    }
    $this->assertDatabaseMissing('attendance_recoveries', ['recovery_workout_session_id' => $id]);
});

it('updates weekly totals and annual activity after corrections, trash and restore', function () {
    $this->post($this->url, historyChange('set') + historySetPayload())->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.volume', 337)->where('summary.exercises', 1)->where('summary.sets', 1)->where('summary.extraSets', 0)->where('summary.plan.fulfilled', 1)->where('summary.plan.onDate', 1));
    $this->post($this->url, historyChange('trash', 3))->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.sets', 0)->where('summary.visits', 0)->where('summary.plan.fulfilled', 0)->has('recentLogs', 0));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->has('activity', 0));
    $this->post($this->url, historyChange('restore', 4))->assertSessionHasNoErrors();
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('activity.2027-01-04.sets', 1));
});

it('charts actual activity by month and removes trashed or foreign sessions', function () {
    $this->get('/progress')->assertInertia(fn (Assert $p) => $p->where('stats.monthly.2027-01.days', 1)->missing('stats.monthly.2027-01.sets'));
    $this->post($this->url, historyChange('set') + historySetPayload())->assertSessionHasNoErrors();
    $this->get('/progress')->assertInertia(fn (Assert $p) => $p->where('stats.monthly.2027-01.sets', 1)->where('stats.monthly.2027-01.volume', 337)->where('stats.records.0.weight', 42.125));
    $owner = auth()->user();
    $this->actingAs(User::factory()->create())->get('/progress')->assertInertia(fn (Assert $p) => $p->has('stats.monthly', 0)->has('stats.records', 0));
    $this->actingAs($owner)->post($this->url, historyChange('trash', 3))->assertSessionHasNoErrors();
    $this->get('/progress')->assertInertia(fn (Assert $p) => $p->has('stats.monthly', 0)->where('stats.volume', 0));
});
