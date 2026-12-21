<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function journeyOperation(string $action, int $version): array
{
    return ['operation' => (string) Str::uuid(), 'action' => $action, 'version' => $version];
}

beforeEach(function () {
    $this->travelTo('2027-01-04 12:00:00');
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->put(route('sports.update'), [
        'birth_year' => 1998, 'sex' => null, 'height_cm' => 175, 'bio' => null,
        'display_name' => 'Alex', 'timezone' => 'America/Santiago', 'week_starts_on' => 1,
        'preferred_weight_unit' => 'kg', 'preferred_body_weight_unit' => 'kg', 'preferred_distance_unit' => 'km', 'show_seconds' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->post('/exercises', [
        'name' => 'Press', 'primary' => 1, 'equipment' => [1], 'type' => 'strength', 'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $exercise = DB::table('exercises')->sole();
    $this->post('/routines', [
        'name' => 'Fuerza', 'goal' => 'Énfasis en brazos', 'split' => 'PPL', 'base' => 0, 'sessions' => [['name' => 'Push A', 'rows' => [[
            'exercise' => $exercise->id, 'sets' => 2, 'min' => 8, 'weight' => 50, 'unit' => 'kg', 'distance_unit' => 'km',
        ]]]],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $template = DB::table('session_templates')->sole();
    $this->post('/calendar/weeks', [
        'start' => '2027-01-04', 'zone' => 'UTC', 'count' => 1, 'weeks' => 2, 'scope' => 'new', 'revision' => 0, 'day' => 0,
        'routine' => DB::table('routines')->value('id'), 'mode' => 'weekly_fixed', 'distribution' => 'custom',
        'days' => [[['template' => $template->id]], [], [], [], [], [], []],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->slot = DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-04')->sole();
    $this->start = ['operation' => (string) Str::uuid(), 'slot' => $this->slot->id, 'zone' => 'UTC'];
    $this->attendance = '/calendar/'.$this->slot->id.'/attendance';
});

it('keeps the planned date, local training date, edits and next comparable workout consistent', function () {
    $plan = DB::table('weekly_plans')->find($this->slot->weekly_plan_id);
    $move = ['week' => $plan->id, 'revision' => $plan->revision, 'action' => 'move', 'source' => $this->slot->id, 'date' => '2027-01-05', 'zone' => 'UTC'];
    $this->post('/calendar/reschedule', $move)->assertRedirect()->assertSessionHasNoErrors();
    $this->post('/calendar/reschedule', $move)->assertSessionHasErrors('action');
    // 23:50 in Santiago, already Wednesday UTC.
    $this->travelTo('2027-01-06 02:50:00');
    $this->post('/workouts', $this->start)->assertRedirect()->assertSessionHasNoErrors();
    $log = DB::table('workout_sessions')->sole();
    $url = '/workouts/'.$log->id;
    $this->post('/workouts', $this->start)->assertRedirect($url);
    $set = ['set' => DB::table('workout_sets')->min('id'), 'weight' => 50, 'unit' => 'kg', 'reps' => 8, 'distance_unit' => 'km', 'done' => true];
    $save = journeyOperation('set', 1) + $set;
    $this->patchJson($url, $save)->assertOk();
    $this->travel(5)->minutes();
    $this->patchJson($url, journeyOperation('pause', 2))->assertOk();
    $this->travel(20)->minutes();
    $this->patchJson($url, journeyOperation('resume', 3))->assertOk();
    $this->patchJson($url, $save)->assertOk()->assertJsonPath('version', 2);
    $this->patchJson($url, journeyOperation('set', 1) + $set)->assertConflict();
    $this->travel(10)->minutes();
    $close = journeyOperation('partial', 4);
    $this->patchJson($url, $close)->assertOk();
    $this->patchJson($url, $close)->assertOk();
    $this->assertDatabaseCount('attendance_records', 1)->assertDatabaseCount('workout_operations', 4);
    $this->assertDatabaseHas('workout_sessions', ['duration_seconds' => 900, 'started_on_local_date' => '2027-01-05']);
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.plan.fulfilled', 1)->where('summary.plan.onDate', 0)->where('summary.partial', 1)->where('summary.volume', 400)->has('openLogs', 0));
    $edit = journeyOperation('set', 5) + ['weight' => 55, 'purpose' => 'work'] + $set;
    $this->post('/history/'.$log->id, $edit)->assertRedirect()->assertSessionHasNoErrors();
    $this->post('/history/'.$log->id, $edit)->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('workout_revisions', 1);
    $this->get('/history')->assertInertia(fn (Assert $p) => $p->where('stats.volume', 440)->where('stats.records.0.weight', 55));
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.volume', 440));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('activity.2027-01-05.sets', 1)->missing('activity.2027-01-06')->where('metrics.fulfilled', 1)->where('metrics.onDate', 0));
    $this->travelTo('2027-01-11 12:00:00');
    $next = DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-11')->sole();
    $this->post('/workouts', ['slot' => $next->id, 'zone' => 'UTC', 'operation' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $this->get('/workouts/'.DB::table('workout_sessions')->max('id'))->assertInertia(fn (Assert $p) => $p->where('rows.0.sets.0.previous.actual_weight_milli', 55000)->where('rows.0.sets.0.planned_weight_milli', 50000)->where('rows.0.sets.0.is_completed', 0)->where('rows.0.sets.1.previous', null));
});

it('attributes a free recovery to its original week through trash, restore and expiration', function () {
    $this->travel(7)->days();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('unconfirmed.1.scheduled_date', '2027-01-04'));
    $this->assertDatabaseCount('attendance_records', 0);
    $data = ['date' => '2027-01-04', 'zone' => 'UTC'];
    $this->post($this->attendance, $data + ['action' => 'absent'])->assertSessionHasNoErrors();
    $this->post('/workouts', ['slot' => null] + $this->start)->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->sole()->id;
    $this->patchJson('/workouts/'.$id, journeyOperation('completed', 1))->assertOk();
    $record = DB::table('attendance_records')->where('workout_session_id', $id)->sole();
    $this->post($this->attendance, $data + ['action' => 'link', 'record' => $record->id])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.extraSessions', 0)->where('summary.visits', 1)->where('summary.plan.fulfilled', 0));
    foreach (['trash', 'restore', 'trash'] as $i => $action) {
        $this->post('/history/'.$id, journeyOperation($action, $i + 2))->assertSessionHasNoErrors();
        $credit = $action === 'restore' ? 1 : 0;
        $this->get('/calendar?date=2027-01-04')->assertInertia(fn (Assert $p) => $p->where('metrics.fulfilled', $credit)->where('metrics.recovered', $credit)->where('metrics.onDate', 0)->has('activity', $credit));
    }
    $this->travel(31)->days();
    $this->artisan('workouts:purge-expired')->assertSuccessful();
    $this->patchJson('/workouts/'.$id, journeyOperation('completed', 1))->assertNotFound();
    $this->assertDatabaseCount('workout_sessions', 0)->assertDatabaseCount('workout_revisions', 0)->assertDatabaseCount('attendance_records', 1);
    $this->assertDatabaseHas('attendance_records', ['attendance_status' => 'absent', 'absence_confirmed' => true]);
});

it('isolates two accounts even when both submit the same operation identifiers', function () {
    $this->post('/workouts', $this->start)->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->sole()->id;
    $close = journeyOperation('completed', 1);
    $this->patchJson('/workouts/'.$id, $close)->assertOk();
    $this->actingAs(User::factory()->create());
    $this->post('/workouts', $this->start)->assertNotFound();
    $this->post($this->attendance, ['action' => 'absent', 'zone' => 'UTC', 'date' => '2027-01-04'])->assertNotFound();
    $this->get('/workouts/'.$id)->assertNotFound();
    $this->patchJson('/workouts/'.$id, $close)->assertNotFound();
    $this->get('/history?workout='.$id)->assertNotFound();
    $this->post('/history/'.$id, journeyOperation('trash', 2))->assertNotFound();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('agenda', 0)->has('recentLogs', 0)->where('summary.visits', 0));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->has('activity', 0)->has('options', 0));
    $this->post('/workouts', ['slot' => null] + $this->start)->assertSessionHasNoErrors();
    $other = DB::table('workout_sessions')->where('user_id', auth()->id())->sole()->id;
    $this->patchJson('/workouts/'.$other, $close)->assertOk();
    $this->get('/history')->assertInertia(fn (Assert $p) => $p->has('logs', 1)->where('logs.0.id', $other));
    $this->actingAs($this->owner)->get('/history')->assertInertia(fn (Assert $p) => $p->has('logs', 1)->where('logs.0.id', $id));
});

it('A05 keeps a cancelled recovery available for relinking after trash', function () {
    $this->travel(1)->days();
    $data = ['date' => '2027-01-04', 'zone' => 'UTC'];
    $this->post($this->attendance, $data + ['action' => 'absent'])->assertSessionHasNoErrors();
    $this->post('/workouts', ['slot' => null] + $this->start)->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->sole()->id;
    $this->patchJson('/workouts/'.$id, journeyOperation('completed', 1))->assertOk();
    $record = DB::table('attendance_records')->where('workout_session_id', $id)->sole();
    $this->post($this->attendance, $data + ['action' => 'link', 'record' => $record->id])->assertSessionHasNoErrors();
    $this->post('/history/'.$id, journeyOperation('trash', 2))->assertSessionHasNoErrors();
    $this->post('/history/'.$id, journeyOperation('restore', 3) + ['as_free' => true])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.extraSessions', 1)->where('summary.plan.fulfilled', 0));
    $this->post($this->attendance, $data + ['action' => 'link', 'record' => $record->id])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.extraSessions', 0)->where('summary.plan.fulfilled', 1));
});

it('A07 keeps original plan credit when advancing the only appointment of next week', function () {
    $weeks = DB::table('weekly_plans')->orderBy('id')->get();
    $source = DB::table('scheduled_sessions')->max('id');
    $this->post('/calendar/reschedule', ['week' => $weeks[0]->id, 'revision' => $weeks[0]->revision, 'next_revision' => $weeks[1]->revision,
        'action' => 'advance', 'source' => $source, 'date' => '2027-01-06', 'zone' => 'UTC'])->assertSessionHasNoErrors();
    $this->travel(2)->days();
    $this->post('/workouts', ['slot' => $source] + $this->start)->assertSessionHasNoErrors();
    $this->patchJson('/workouts/'.DB::table('workout_sessions')->sole()->id, journeyOperation('completed', 1))->assertOk();
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('metrics.fulfilled', 0)->where('metrics.total', 1)->where('activity.2027-01-06.sessions', 1));
    $this->get('/calendar?date=2027-01-11')->assertInertia(fn (Assert $p) => $p->where('metrics.fulfilled', 1)->where('metrics.onDate', 0)->where('metrics.total', 1)->has('slots', 0));
});

it('A08 discards no confirmed data on a rejected late offline save', function () {
    $this->post('/workouts', $this->start)->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->sole()->id;
    $data = ['set' => DB::table('workout_sets')->min('id'), 'weight' => '0', 'unit' => 'kg', 'distance_unit' => 'km', 'done' => true, 'reps' => 8];
    $this->patchJson('/workouts/'.$id, journeyOperation('set', 1) + $data)->assertOk();
    $this->patchJson('/workouts/'.$id, journeyOperation('completed', 2))->assertOk();
    $this->patchJson('/workouts/'.$id, journeyOperation('set', 2) + ['weight' => 90] + $data)->assertConflict();
    $this->get('/progress')->assertInertia(fn (Assert $p) => $p->where('stats.count', 1)->where('stats.volume', 0));
    $this->assertDatabaseHas('workout_sets', ['id' => $data['set'], 'actual_weight_milli' => 0, 'is_completed' => true]);
    $this->assertDatabaseHas('workout_sets', ['actual_weight_milli' => null, 'is_completed' => false]);
    $this->assertDatabaseCount('workout_operations', 2);
});

it('A01 displays corrected attendance on the same date in both calendar views', function () {
    $this->post('/workouts', $this->start)->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->sole()->id;
    $this->patchJson('/workouts/'.$id, journeyOperation('completed', 1))->assertOk();
    $this->travel(1)->days();
    $this->post('/history/'.$id, journeyOperation('info', 2) + ['name' => 'Push', 'date' => '2027-01-05', 'status' => 'completed'])->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.dates', ['2027-01-05'])->where('summary.plan.onDate', 0));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('activity.2027-01-05.sessions', 1)->missing('activity.2027-01-04')->where('markers.0.attendance_status', 'present_no_detail')->where('markers.0.scheduled_date', '2027-01-05'));

    $this->travelTo('2027-02-01 12:00:00');
    $this->post('/history/'.$id, journeyOperation('info', 3) + ['name' => 'Push', 'date' => '2027-02-01', 'status' => 'completed'])->assertSessionHasNoErrors();
    $this->get('/calendar?date=2027-01-04')->assertInertia(fn (Assert $p) => $p->has('markers', 1)->where('markers.0.scheduled_date', '2027-01-11')->where('slots.0.scheduled_date', '2027-01-04'));
    $this->get('/calendar?date=2027-02-01')->assertInertia(fn (Assert $p) => $p->has('markers', 1)->where('markers.0.scheduled_date', '2027-02-01')->where('activity.2027-02-01.sessions', 1));
});

it('A02 aligns an existing plan after changing the first weekday', function () {
    $this->travel(6)->days();
    $this->put(route('sports.update'), [
        'birth_year' => 1998, 'sex' => null, 'height_cm' => 175, 'bio' => null, 'display_name' => 'Alex', 'timezone' => 'America/Santiago', 'week_starts_on' => 7,
        'preferred_weight_unit' => 'kg', 'preferred_body_weight_unit' => 'kg', 'preferred_distance_unit' => 'km', 'show_seconds' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->owner->fresh())->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.start', '2027-01-04'));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('start', '2027-01-04'));
});

it('A03 accepts a decimal comma in the workout request', function () {
    $this->post('/workouts', $this->start)->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->sole()->id;
    $this->patchJson('/workouts/'.$id, journeyOperation('set', 1) + ['set' => DB::table('workout_sets')->min('id'), 'weight' => '52,125', 'unit' => 'kg', 'distance_unit' => 'km', 'done' => true, 'reps' => 8])->assertOk();
    $this->patchJson('/workouts/'.$id, journeyOperation('set', 2) + ['set' => DB::table('workout_sets')->min('id'), 'weight' => '5.2,125', 'unit' => 'kg', 'distance_unit' => 'km', 'done' => true, 'reps' => 8])->assertUnprocessable()->assertJsonValidationErrors('weight');
    $this->assertDatabaseHas('workout_sets', ['actual_weight_milli' => 52125]);
});

it('A04 compares only the same session in the source version', function (string $name, ?int $expected) {
    $this->post('/workouts', $this->start)->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->sole()->id;
    $this->patchJson('/workouts/'.$id, journeyOperation('set', 1) + ['set' => DB::table('workout_sets')->min('id'), 'weight' => 52, 'unit' => 'kg', 'distance_unit' => 'km', 'done' => true, 'reps' => 8])->assertOk();
    $this->patchJson('/workouts/'.$id, journeyOperation('completed', 2))->assertOk();
    $routine = DB::table('routines')->sole();
    $row = ['exercise' => DB::table('exercises')->value('id'), 'sets' => 2, 'min' => 8, 'weight' => 60, 'unit' => 'kg', 'distance_unit' => 'km'];
    $this->put('/routines/'.$routine->id, ['name' => 'Fuerza', 'split' => 'PPL', 'base' => 1, 'sessions' => [['name' => $name, 'rows' => [$row]]]])->assertSessionHasNoErrors();
    $this->post('/calendar/weeks', ['start' => '2027-01-18', 'zone' => 'UTC', 'count' => 1, 'weeks' => 1, 'scope' => 'new', 'revision' => 0, 'day' => 0, 'routine' => $routine->id, 'mode' => 'weekly_fixed', 'distribution' => 'custom', 'days' => [[['template' => DB::table('session_templates')->max('id')]], [], [], [], [], [], []]])->assertSessionHasNoErrors();
    $this->travel(14)->days();
    $this->post('/workouts', ['slot' => DB::table('scheduled_sessions')->max('id'), 'zone' => 'UTC', 'operation' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $this->get('/workouts/'.DB::table('workout_sessions')->max('id'))->assertInertia(fn (Assert $p) => $p->where('rows.0.sets.0.planned_weight_milli', 60000)->where('rows.0.sets.0.previous', fn ($previous) => data_get($previous, 'actual_weight_milli') === $expected));
    $latest = DB::table('workout_sessions')->max('id');
    $this->patchJson('/workouts/'.$latest, journeyOperation('set', 1) + ['set' => DB::table('workout_sets')->max('id'), 'weight' => 110, 'unit' => 'lb', 'distance_unit' => 'km', 'done' => true, 'reps' => 10])->assertOk();
    $this->patchJson('/workouts/'.$latest, journeyOperation('partial', 2))->assertOk();
    $this->get('/progress/exercises')->assertInertia(fn (Assert $p) => $p
        ->has('groups', $expected ? 1 : 2)
        ->where('groups.0.name', 'Fuerza · '.$name)
        ->has('groups.0.sessions', $expected ? 2 : 1)
        ->where('groups.0.records.load.value', $expected ? 52 : 110)
        ->where('groups.0.records.load.workout', $expected ? $id : $latest)
        ->where('groups.0.records.reps.value', 10)
        ->where('groups.0.sessions.'.($expected ? 1 : 0).'.volume', 498.952));
})->with([['Push A', 52000], ['Push B', null]]);

it('A06 passes the account timezone to monthly progress', function () {
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('calendarSettings.timezone', 'America/Santiago'));
    $this->get('/progress')->assertInertia(fn (Assert $p) => $p->where('calendarSettings.timezone', 'America/Santiago'));
});

it('removes an unconfirmed series without changing the weekly execution target', function () {
    $this->post('/workouts', $this->start)->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->sole()->id;
    $sets = DB::table('workout_sets')->orderBy('set_number')->pluck('id');
    $data = ['set' => $sets[0], 'weight' => 52, 'unit' => 'kg', 'distance_unit' => 'km', 'done' => true, 'reps' => 8];
    $this->patchJson('/workouts/'.$id, journeyOperation('set', 1) + $data)->assertOk();
    $this->patchJson('/workouts/'.$id, journeyOperation('remove_set', 2) + ['set' => $sets[0]])->assertUnprocessable();
    $remove = journeyOperation('remove_set', 2) + ['set' => $sets[1]];
    $this->patchJson('/workouts/'.$id, $remove)->assertOk();
    $this->patchJson('/workouts/'.$id, $remove)->assertOk()->assertJsonPath('version', 3);
    $this->get('/workouts/'.$id)->assertInertia(fn (Assert $p) => $p->has('rows.0.sets', 1));
    $this->patchJson('/workouts/'.$id, journeyOperation('partial', 3))->assertOk();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.visits', 1)
        ->where('summary.execution.exercises', 1)->where('summary.execution.completedExercises', 0)
        ->where('summary.execution.sets', 2)->where('summary.execution.completedSets', 1));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('week.goal', 'Énfasis en brazos')->where('week.ends_on', '2027-01-17'));
});

it('uses only owned, live, confirmed work sets and separates exercise variants', function () {
    $exercise = DB::table('exercises')->sole()->id;
    $this->put('/exercises/'.$exercise, [
        'name' => 'Press', 'primary' => 1, 'equipment' => [1], 'type' => 'strength',
        'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg', 'variants' => ['Inclinado'],
    ])->assertSessionHasNoErrors();
    $variant = DB::table('exercise_variants')->sole()->id;
    $this->post('/workouts', ['slot' => null] + $this->start)->assertSessionHasNoErrors();
    $workout = DB::table('workout_sessions')->sole()->id;
    $url = '/workouts/'.$workout;
    $this->patchJson($url, journeyOperation('add', 1) + ['exercise' => $exercise, 'variant' => $variant])->assertOk();
    $row = DB::table('workout_exercises')->sole()->id;
    $data = ['unit' => 'kg', 'distance_unit' => 'km', 'done' => true, 'reps' => 8];
    $this->patchJson($url, journeyOperation('set', 2) + ['set' => DB::table('workout_sets')->max('id'), 'weight' => 30] + $data)->assertOk();
    $this->patchJson($url, journeyOperation('more', 3) + ['row' => $row, 'purpose' => 'warmup'])->assertOk();
    $this->patchJson($url, journeyOperation('set', 4) + ['set' => DB::table('workout_sets')->max('id'), 'weight' => 100] + $data)->assertOk();
    $this->patchJson($url, journeyOperation('more', 5) + ['row' => $row])->assertOk();
    $this->get('/progress/exercises')->assertInertia(fn (Assert $p) => $p->has('groups', 0));
    $this->patchJson($url, journeyOperation('completed', 6))->assertOk();
    $selection = $exercise.':'.$variant;
    $this->get('/progress/exercises?series='.$selection)->assertInertia(fn (Assert $p) => $p
        ->where('selection', $selection)->where('choices.0.name', 'Press · Inclinado')->where('groups.0.name', 'Sesiones libres')
        ->where('groups.0.sessions.0.sets', 1)->where('groups.0.records.load.value', 30)->where('groups.0.sessions.0.volume', 240));
    $this->post('/history/'.$workout, journeyOperation('trash', 7))->assertSessionHasNoErrors();
    $this->get('/progress/exercises')->assertInertia(fn (Assert $p) => $p->has('groups', 0));
    $this->post('/history/'.$workout, journeyOperation('restore', 8))->assertSessionHasNoErrors();
    $this->get('/progress/exercises')->assertInertia(fn (Assert $p) => $p->has('groups', 1));
    $this->actingAs(User::factory()->create())->get('/progress/exercises?series='.$selection)->assertNotFound();
});

it('shows which dated sets triggered a plateau and recalculates after corrections', function () {
    $exercise = DB::table('exercises')->sole()->id;
    foreach (['2027-01-04', '2027-01-11', '2027-01-18', '2027-01-25', '2027-02-01', '2027-02-01'] as $i => $date) {
        $this->travelTo($date.' 12:00:00');
        $this->post('/workouts', ['slot' => null, 'operation' => (string) Str::uuid(), 'zone' => 'UTC'])->assertSessionHasNoErrors();
        $workout = DB::table('workout_sessions')->max('id');
        $url = '/workouts/'.$workout;
        $this->patchJson($url, journeyOperation('add', 1) + ['exercise' => $exercise])->assertOk();
        $set = DB::table('workout_sets')->max('id');
        $this->patchJson($url, journeyOperation('set', 2) + [
            'set' => $set, 'weight' => $i === 0 ? 110 : 50, 'unit' => $i === 0 ? 'lb' : 'kg',
            'distance_unit' => 'km', 'done' => true, 'reps' => 8,
        ])->assertOk();
        $version = 3;
        if ($i === 0) {
            $row = DB::table('workout_exercises')->where('workout_session_id', $workout)->sole()->id;
            $this->patchJson($url, journeyOperation('more', $version++) + ['row' => $row])->assertOk();
            $this->patchJson($url, journeyOperation('set', $version++) + [
                'set' => DB::table('workout_sets')->max('id'), 'weight' => 20, 'unit' => 'kg',
                'distance_unit' => 'km', 'done' => true, 'reps' => 15,
            ])->assertOk();
        }
        $this->patchJson($url, journeyOperation('completed', $version))->assertOk();
    }

    $this->get('/progress/exercises')->assertInertia(fn (Assert $p) => $p
        ->where('groups.0.stagnation.status', 'plateau')->where('groups.0.stagnation.days', 28)
        ->has('groups.0.stagnation.efforts', 5)->where('groups.0.stagnation.efforts.4.workout', $workout));

    $this->post('/history/'.$workout, journeyOperation('set', 4) + [
        'set' => $set, 'purpose' => 'work', 'weight' => 55, 'unit' => 'kg', 'distance_unit' => 'km', 'done' => true, 'reps' => 8,
    ])->assertSessionHasNoErrors();
    $this->get('/progress/exercises')->assertInertia(fn (Assert $p) => $p
        ->where('groups.0.stagnation.status', 'progress')->where('groups.0.stagnation.efforts.4.kg', 55));

    $this->post('/history/'.$workout, journeyOperation('trash', 5))->assertSessionHasNoErrors();
    $this->get('/progress/exercises')->assertInertia(fn (Assert $p) => $p
        ->where('groups.0.stagnation.status', 'plateau')->where('groups.0.stagnation.efforts.4.kg', 50));
});
