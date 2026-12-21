<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function weekRequest(): array
{
    $ids = DB::table('session_templates')->orderBy('id')->pluck('id');

    return [
        'start' => '2027-01-04', 'zone' => 'UTC', 'count' => 2, 'weeks' => 2, 'scope' => 'new', 'revision' => 0, 'day' => 0,
        'routine' => DB::table('routines')->value('id'), 'mode' => 'weekly_fixed', 'distribution' => 'rotate',
        'days' => [[['template' => $ids[0], 'time' => '08:00']], [], [['template' => $ids[1]]], [], [], [], []],
    ];
}
beforeEach(function () {
    $this->travelTo('2027-01-04 10:00:00');
    $this->actingAs(User::factory()->create())->post('/exercises', [
        'name' => 'Press', 'primary' => 1, 'equipment' => [1], 'type' => 'strength', 'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg',
    ])->assertSessionHasNoErrors();
    $row = ['exercise' => DB::table('exercises')->value('id'), 'sets' => 3, 'min' => 8, 'max' => 12, 'weight' => 50.125, 'unit' => 'kg', 'distance_unit' => 'km'];
    $this->routineData = ['base' => 0, 'name' => 'PPL', 'split' => 'PPL', 'sessions' => array_map(fn ($name) => ['name' => $name, 'rows' => [$row]], ['Push', 'Pull', 'Legs'])];
    $this->post('/routines', $this->routineData)->assertSessionHasNoErrors();
});
it('rotates across weeks with targets and dashboard data', function () {
    $this->post('/calendar/weeks', weekRequest())->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseCount('weekly_plans', 2);
    $this->assertDatabaseCount('scheduled_sessions', 4);
    $this->assertDatabaseHas('scheduled_session_exercises', ['target_weight_milli' => 50125, 'target_reps_min' => 8]);
    $this->get('/calendar?date=2027-01-13')->assertInertia(fn (Assert $p) => $p->component('Calendar')->where('start', '2027-01-11')->has('slots', 2)->where('slots.0.snapshot.name', 'Legs')->where('slots.1.snapshot.name', 'Push'));
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('agenda.0.name', 'Push')->where('ranges.0.week_kind', 'habitual'));
});
it('restarts weekly and counts two sessions on one date once', function () {
    $d = weekRequest();
    $d['distribution'] = 'restart';
    $d['count'] = 1;
    $d['days'][0][] = $d['days'][2][0];
    $d['days'][2] = [];
    $this->post('/calendar/weeks', $d)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('scheduled_sessions', 4);
    $this->assertDatabaseHas('training_periods', ['training_days' => 1]);
    $this->get('/calendar?date=2027-01-11')->assertInertia(fn (Assert $p) => $p->where('slots.0.snapshot.name', 'Push')->where('slots.1.scheduled_date', '2027-01-11')->where('week.week_kind', 'habitual'));
});
it('requires hybrid mode to mix sessions and preserves their origin', function () {
    $d = weekRequest();
    $this->post('/routines', ['name' => 'Otra'] + $this->routineData);
    $d['distribution'] = 'custom';
    $d['days'][2][0]['template'] = DB::table('session_templates')->max('id');
    $this->post('/calendar/weeks', $d)->assertSessionHasErrors('days');
    $this->assertDatabaseCount('training_periods', 0);
    $this->post('/calendar/weeks', ['mode' => 'hybrid'] + $d)->assertSessionHasNoErrors();
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('slots.1.snapshot.routine', 'Otra')->where('week.week_kind', 'adapted'));
});
it('rejects overlapping weeks and stale edits atomically', function () {
    $d = weekRequest();
    $this->post('/calendar/weeks', $d);
    $this->post('/calendar/weeks', ['start' => '2027-01-11'] + $d)->assertSessionHasErrors('days');
    $this->post('/calendar/weeks', ['scope' => 'day'] + $d)->assertSessionHasErrors('days');
    $this->assertDatabaseCount('training_periods', 1);
    $this->assertDatabaseCount('weekly_plans', 2);
});
it('limits reductions to the requested scope', function (string $scope, int $remaining) {
    $d = weekRequest();
    $this->post('/calendar/weeks', $d);
    $d['scope'] = $scope;
    $d['revision'] = DB::table('weekly_plans')->sum('revision');
    $d['days'][0] = [];
    $this->post('/calendar/weeks', $d)->assertSessionHasNoErrors();
    expect(DB::table('scheduled_sessions')->whereNull('deleted_at')->count())->toBe($remaining);
    $this->assertDatabaseHas('weekly_plans', ['week_start_date' => '2027-01-04', 'week_kind' => 'adapted']);
})->with([['day', 3], ['week', 3], ['remaining', 2]]);
it('keeps the habitual classification after reordering', function () {
    $d = weekRequest();
    $this->post('/calendar/weeks', $d);
    $d['scope'] = 'week';
    $d['revision'] = DB::table('weekly_plans')->sum('revision');
    [$d['days'][0],$d['days'][2]] = [$d['days'][2], $d['days'][0]];
    $this->post('/calendar/weeks', $d)->assertSessionHasNoErrors();
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('slots.0.snapshot.name', 'Pull')->where('week.week_kind', 'habitual'));
});
it('keeps a snapshot when a routine changes', function () {
    $d = weekRequest();
    $this->post('/calendar/weeks', $d);
    $this->routineData['sessions'][0]['name'] = 'Otro nombre';
    $this->put('/routines/'.$d['routine'], ['base' => 1] + $this->routineData)->assertSessionHasNoErrors();
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('slots.0.snapshot.name', 'Push')->where('slots.0.snapshot.version', 1)->where('options.0.name', 'Otro nombre'));
});
it('does not expose or schedule another users sessions', function () {
    $d = weekRequest();
    $this->post('/calendar/weeks', $d);
    $this->actingAs(User::factory()->create())->get('/calendar')->assertInertia(fn (Assert $p) => $p->has('slots', 0)->has('options', 0)->has('saved', 0));
    $this->post('/calendar/weeks', $d)->assertSessionHasErrors('days');
    $this->post('/calendar/weeks', ['scope' => 'week'] + $d)->assertNotFound();
});
it('rejects changes to completed sessions or past dates', function () {
    $d = weekRequest();
    $this->post('/calendar/weeks', $d);
    $d['scope'] = 'day';
    $d['revision'] = DB::table('weekly_plans')->sum('revision');
    $d['days'][0] = [];
    DB::table('scheduled_sessions')->update(['completed_at' => now()]);
    $this->post('/calendar/weeks', $d)->assertSessionHasErrors('days');
    DB::table('scheduled_sessions')->update(['completed_at' => null]);
    $this->travel(1)->days();
    $this->post('/calendar/weeks', $d)->assertSessionHasErrors('days');
    $this->assertDatabaseMissing('scheduled_sessions', ['planning_status' => 'cancelled']);
    expect(DB::table('scheduled_sessions')->whereNull('deleted_at')->count())->toBe(4);
});
it('respects the local date and Sunday preference', function () {
    $this->travelTo('2027-01-04 01:00:00');
    auth()->user()->preferences()->create(['timezone' => 'America/Santiago', 'week_starts_on' => 7]);
    auth()->user()->refresh();
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('today', '2027-01-03')->where('start', '2027-01-03'));
    $this->post('/calendar/weeks', weekRequest())->assertSessionHasErrors('start');
    $this->post('/calendar/weeks', ['start' => '2027-01-03'] + weekRequest())->assertSessionHasNoErrors();
});

it('retains the original session when adjusting time after a revision', function () {
    $data = weekRequest();
    $this->post('/calendar/weeks', $data)->assertSessionHasNoErrors();
    $original = DB::table('scheduled_sessions')->where('scheduled_date', $data['start'])->value('id');
    $this->put('/routines/'.$data['routine'], ['base' => 1] + $this->routineData)->assertSessionHasNoErrors();
    $data['scope'] = 'day';
    $data['revision'] = DB::table('weekly_plans')->sum('revision');
    $data['days'][0][0]['time'] = '15:20';
    $this->post('/calendar/weeks', $data)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $original, 'scheduled_time' => '15:20', 'deleted_at' => null]);
    $this->assertDatabaseCount('scheduled_sessions', 4);
});
it('rejects a mismatched day count and locked weeks', function () {
    $data = weekRequest();
    $this->post('/calendar/weeks', ['count' => 1] + $data)->assertSessionHasErrors('days');
    $this->assertDatabaseCount('weekly_plans', 0);
    $this->post('/calendar/weeks', $data)->assertSessionHasNoErrors();
    DB::table('weekly_plans')->update(['is_locked' => true]);
    $this->post('/calendar/weeks', ['scope' => 'week', 'revision' => DB::table('weekly_plans')->sum('revision')] + $data)->assertSessionHasErrors('days');
});
