<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function changeRequest(string $action = 'move', string $date = '2027-01-05'): array
{
    $weeks = DB::table('weekly_plans')->orderBy('week_start_date')->get();
    $source = DB::table('scheduled_sessions')->where('scheduled_date', in_array($action, ['advance', 'extra']) ? '2027-01-11' : '2027-01-04')->first();

    return ['week' => $weeks[0]->id, 'revision' => $weeks[0]->revision, 'next_revision' => $weeks[1]->revision,
        'action' => $action, 'source' => $source?->id, 'zone' => 'UTC', 'date' => $date];
}

beforeEach(function () {
    $this->travelTo('2027-01-04 09:00:00');
    $this->actingAs(User::factory()->create())->post('/exercises', [
        'name' => 'Press', 'primary' => 1, 'equipment' => [1], 'type' => 'strength', 'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg',
    ])->assertSessionHasNoErrors();
    $row = ['exercise' => DB::table('exercises')->value('id'), 'sets' => 3, 'min' => 6, 'weight' => 75, 'unit' => 'kg', 'distance_unit' => 'km'];
    $this->post('/routines', ['name' => 'PPL', 'base' => 0, 'split' => 'PPL', 'sessions' => array_map(fn ($name) => ['name' => $name, 'rows' => [$row]], ['Push', 'Pull', 'Legs'])])->assertSessionHasNoErrors();
    $ids = DB::table('session_templates')->orderBy('id')->pluck('id');
    $this->post('/calendar/weeks', [
        'start' => '2027-01-04', 'zone' => 'UTC', 'count' => 3, 'weeks' => 2, 'scope' => 'new', 'revision' => 0, 'day' => 0,
        'routine' => DB::table('routines')->value('id'), 'mode' => 'weekly_fixed', 'distribution' => 'custom',
        'days' => [[['template' => $ids[0], 'time' => '10:00']], [], [['template' => $ids[1], 'time' => '18:00']], [], [['template' => $ids[2]], ['template' => $ids[0]]], [], []],
    ])->assertSessionHasNoErrors();
});
it('moves to rest with the same exercise identities and records history', function () {
    $data = changeRequest();
    $this->post('/calendar/reschedule', $data)->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $data['source'], 'original_scheduled_date' => '2027-01-04', 'scheduled_date' => '2027-01-05', 'planning_status' => 'rescheduled']);
    $this->assertDatabaseHas('scheduled_session_exercises', ['scheduled_session_id' => $data['source'], 'target_weight_milli' => 75000, 'applies_from_date' => '2027-01-05']);
    $this->assertDatabaseCount('schedule_exceptions', 1);
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('week.week_kind', 'habitual')->where('events.0.event_type', 'move')->where('slots.0.scheduled_date', '2027-01-05')->has('markers', 8));
    $this->post('/calendar/reschedule', $data)->assertSessionHasErrors('action');
    $this->assertDatabaseCount('reschedule_events', 1);
});
it('automatically swaps with one pending session, keeping time slots', function () {
    $data = changeRequest('move', '2027-01-06');
    $target = DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-06')->value('id');
    $this->post('/calendar/reschedule', $data)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $data['source'], 'scheduled_date' => '2027-01-06', 'scheduled_time' => '18:00']);
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $target, 'scheduled_date' => '2027-01-04', 'scheduled_time' => '10:00']);
    $this->assertDatabaseHas('reschedule_events', ['event_type' => 'swap', 'target_scheduled_session_id' => $target]);
});
it('requires the exact target when multiple sessions are scheduled', function () {
    $data = changeRequest('move', '2027-01-08');
    $ids = DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-08')->pluck('id');
    $this->post('/calendar/reschedule', $data)->assertSessionHasErrors('action');
    $this->post('/calendar/reschedule', ['target' => $data['source']] + $data)->assertSessionHasErrors('action');
    $this->post('/calendar/reschedule', ['target' => $ids[1]] + $data)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $ids[0], 'scheduled_date' => '2027-01-08']);
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $ids[1], 'scheduled_date' => '2027-01-04']);
});
it('rejects ordinary cross-week and invalid advance requests', function () {
    $this->post('/calendar/reschedule', changeRequest('move', '2027-01-11'))->assertSessionHasErrors('action');
    $this->post('/calendar/reschedule', ['source' => changeRequest()['source']] + changeRequest('advance'))->assertSessionHasErrors('action');
    $this->post('/calendar/reschedule', changeRequest('advance', '2027-01-06'))->assertSessionHasErrors('action');
    $this->post('/calendar/reschedule', ['next_revision' => 100] + changeRequest('extra'))->assertSessionHasErrors('action');
    $this->assertDatabaseCount('reschedule_events', 0);
});
it('advances without duplicating a session or its targets', function () {
    $data = changeRequest('advance');
    $this->post('/calendar/reschedule', $data)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('scheduled_sessions', 8);
    $this->assertDatabaseCount('scheduled_session_exercises', 8);
    $this->assertDatabaseMissing('scheduled_sessions', ['scheduled_date' => '2027-01-11']);
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $data['source'], 'weekly_plan_id' => $data['week'], 'original_scheduled_date' => '2027-01-11', 'session_kind' => 'advance']);
    $this->get('/calendar?date=2027-01-11')->assertInertia(fn (Assert $p) => $p->has('slots', 3)->where('week.week_kind', 'habitual')->where('events.0.event_type', 'advance'));
});
it('copies an extra while leaving the future session intact', function () {
    $data = changeRequest('extra');
    $this->post('/calendar/reschedule', $data)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('scheduled_sessions', 9);
    $this->assertDatabaseCount('scheduled_session_exercises', 9);
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $data['source'], 'scheduled_date' => '2027-01-11', 'planning_status' => 'planned']);
    $copy = DB::table('scheduled_sessions')->where('scheduled_date', $data['date'])->first();
    expect($copy->id)->not->toBe($data['source']);
    $this->assertDatabaseHas('scheduled_session_exercises', ['scheduled_session_id' => $copy->id, 'target_weight_milli' => 75000]);
});
it('adds free and saved extras without modifying routines', function () {
    $this->post('/calendar/reschedule', changeRequest('free'))->assertSessionHasNoErrors();
    $this->post('/calendar/reschedule', ['template' => DB::table('session_templates')->value('id')] + changeRequest('saved', '2027-01-07'))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('session_templates', 3);
    $this->assertDatabaseCount('scheduled_session_exercises', 9);
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('agenda.1.name', 'Entrenamiento libre'));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('week.week_kind', 'habitual')->where('slots.1.session_kind', 'extra')->has('events', 2));
});
it('rejects past, locked and completed changes', function () {
    $data = changeRequest();
    DB::table('weekly_plans')->update(['is_locked' => true]);
    $this->post('/calendar/reschedule', $data)->assertSessionHasErrors('action');
    DB::table('weekly_plans')->update(['is_locked' => false]);
    DB::table('scheduled_sessions')->where('id', $data['source'])->update(['completed_at' => now()]);
    $this->post('/calendar/reschedule', $data)->assertSessionHasErrors('action');
    DB::table('scheduled_sessions')->update(['completed_at' => null]);
    $this->travel(1)->days();
    $this->post('/calendar/reschedule', $data)->assertSessionHasErrors('action');
    $this->assertDatabaseCount('reschedule_events', 0);
});
it('isolates calendars and their change logs by user', function () {
    $data = changeRequest();
    $this->post('/calendar/reschedule', $data)->assertSessionHasNoErrors();
    $this->actingAs(User::factory()->create())->get('/calendar')->assertInertia(fn (Assert $p) => $p->has('markers', 0)->has('future', 0)->has('events', 0));
    $this->post('/calendar/reschedule', $data)->assertNotFound();
    $this->assertDatabaseCount('reschedule_events', 1);
});
it('requires authentication', function () {
    auth()->logout();
    $this->post('/calendar/reschedule', changeRequest())->assertRedirect('/login');
});

it('preserves free sessions and rescheduled targets during a weekly edit', function () {
    $this->post('/calendar/reschedule', changeRequest('free'))->assertSessionHasNoErrors();
    $this->post('/calendar/reschedule', changeRequest('move', '2027-01-07'))->assertSessionHasNoErrors();
    $week = DB::table('weekly_plans')->orderBy('week_start_date')->first();
    $slots = DB::table('scheduled_sessions')->where('weekly_plan_id', $week->id)->orderBy('order_index')->get();
    $days = array_fill(0, 7, []);
    foreach ($slots as $s) {
        $days[(int) substr($s->scheduled_date, -2) - 4][] = ['template' => (int) $s->session_template_id, 'time' => $s->scheduled_time];
    }
    $days[3][0]['time'] = '12:30';
    $this->post('/calendar/weeks', [
        'start' => $week->week_start_date, 'zone' => 'UTC', 'count' => 3, 'weeks' => 1, 'scope' => 'week',
        'revision' => DB::table('weekly_plans')->sum('revision'), 'day' => 0, 'routine' => DB::table('routines')->value('id'),
        'mode' => 'weekly_fixed', 'distribution' => 'custom', 'days' => $days,
    ])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('scheduled_sessions', ['source_type' => 'free', 'scheduled_date' => '2027-01-05', 'deleted_at' => null]);
    $this->assertDatabaseHas('scheduled_sessions', ['original_scheduled_date' => '2027-01-04', 'scheduled_date' => '2027-01-07', 'scheduled_time' => '12:30', 'deleted_at' => null]);
    $this->assertDatabaseHas('weekly_plans', ['id' => $week->id, 'week_kind' => 'habitual']);
});
it('protects the following week against stale edits after an advance', function () {
    $before = DB::table('weekly_plans')->sum('revision');
    $this->post('/calendar/reschedule', changeRequest('advance'))->assertSessionHasNoErrors();
    $this->post('/calendar/weeks', [
        'start' => '2027-01-11', 'zone' => 'UTC', 'count' => 3, 'weeks' => 1, 'scope' => 'day', 'revision' => $before, 'day' => 2,
        'routine' => DB::table('routines')->value('id'), 'mode' => 'weekly_fixed', 'distribution' => 'custom', 'days' => array_fill(0, 7, []),
    ])->assertSessionHasErrors('days');
    $this->assertDatabaseHas('scheduled_sessions', ['scheduled_date' => '2027-01-13', 'deleted_at' => null]);
});
it('rejects swapping with a completed destination and leaves both dates intact', function () {
    DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-06')->update(['completed_at' => now()]);
    $data = changeRequest('move', '2027-01-06');
    $this->post('/calendar/reschedule', $data)->assertSessionHasErrors('action');
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $data['source'], 'scheduled_date' => '2027-01-04']);
    $this->assertDatabaseCount('reschedule_events', 0);
});
