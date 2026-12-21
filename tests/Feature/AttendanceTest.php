<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function attendanceInput(string $action): array
{
    return ['action' => $action, 'date' => '2027-01-04', 'zone' => 'UTC'];
}
function attendanceStart(?int $id): array
{
    return ['slot' => $id, 'zone' => 'UTC', 'operation' => (string) Str::uuid()];
}
beforeEach(function () {
    $this->travelTo('2027-01-04 10:00:00');
    $this->actingAs(User::factory()->create())->post('/exercises', [
        'name' => 'Press', 'primary' => 1, 'equipment' => [1], 'type' => 'strength', 'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg',
    ])->assertSessionHasNoErrors();
    $row = ['exercise' => DB::table('exercises')->value('id'), 'sets' => 2, 'min' => 8, 'weight' => 50, 'unit' => 'kg', 'distance_unit' => 'km'];
    $this->post('/routines', ['name' => 'PPL', 'base' => 0, 'split' => 'PPL', 'sessions' => array_map(fn ($name) => ['name' => $name, 'rows' => [$row]], ['Pull', 'Legs'])])->assertSessionHasNoErrors();
    $ids = DB::table('session_templates')->orderBy('id')->pluck('id');
    $this->post('/calendar/weeks', [
        'start' => '2027-01-04', 'zone' => 'UTC', 'count' => 2, 'weeks' => 2, 'scope' => 'new', 'revision' => 0, 'day' => 0,
        'routine' => DB::table('routines')->value('id'), 'mode' => 'weekly_fixed', 'distribution' => 'custom',
        'days' => [[['template' => $ids[0]]], [['template' => $ids[1]]], [], [], [], [], []],
    ])->assertSessionHasNoErrors();
    $this->slot = DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-04')->value('id');
    $this->url = '/calendar/'.$this->slot.'/attendance';
});
it('asks on return without marking absences or rests', function () {
    $this->travel(3)->days();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('unconfirmed', 2));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->has('slots', 2)->where('slots.0.attendance', null)->where('metrics.total', 2));
    $this->assertDatabaseCount('attendance_records', 0);
});
it('records attendance alone without fake execution or duplicates', function () {
    $this->post($this->url, attendanceInput('present') + ['completion' => 'partial'])->assertSessionHasNoErrors();
    $this->post($this->url, attendanceInput('absent'))->assertSessionHasErrors('attendance');
    $this->assertDatabaseCount('attendance_records', 1);
    $this->assertDatabaseHas('attendance_records', ['attendance_status' => 'present_no_detail', 'declared_completion' => 'partial', 'has_detail' => false]);
    $this->assertDatabaseCount('workout_sessions', 0);
    $this->assertDatabaseCount('workout_sets', 0);
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('metrics.fulfilled', 1)->where('metrics.onDate', 1));
});
it('counts partial training with verified sets exactly once', function () {
    $this->post('/workouts', attendanceStart($this->slot));
    $id = DB::table('workout_sessions')->value('id');
    $this->post($this->url, attendanceInput('absent'))->assertSessionHasErrors('attendance');
    $this->patchJson('/workouts/'.$id, ['action' => 'set', 'version' => 1, 'operation' => (string) Str::uuid(), 'set' => DB::table('workout_sets')->value('id'), 'unit' => 'kg', 'weight' => '25', 'distance_unit' => 'km', 'reps' => 5, 'done' => true])->assertOk();
    $finish = ['action' => 'partial', 'version' => 2, 'operation' => (string) Str::uuid()];
    $this->patchJson('/workouts/'.$id, $finish)->assertOk();
    $this->patchJson('/workouts/'.$id, $finish)->assertOk();
    $this->assertDatabaseCount('attendance_records', 1);
    $this->assertDatabaseHas('attendance_records', ['attendance_status' => 'present', 'has_detail' => true, 'declared_completion' => 'partial']);
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('metrics.fulfilled', 1)->where('metrics.onDate', 1));
});
it('preserves the original absence and other sessions during recovery', function () {
    $this->travel(1)->days();
    $this->post($this->url, attendanceInput('absent'))->assertSessionHasNoErrors();
    $book = attendanceInput('book') + ['destination' => '2027-01-05'];
    $this->post($this->url, $book)->assertSessionHasNoErrors();
    $this->post($this->url, $book)->assertSessionHasErrors('attendance');
    $recovery = DB::table('scheduled_sessions')->where('is_recovery_slot', true)->first();
    expect(DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-05')->count())->toBe(2);
    $this->assertDatabaseHas('scheduled_session_exercises', ['scheduled_session_id' => $recovery->id, 'target_weight_milli' => 50000]);
    $this->assertDatabaseHas('attendance_records', ['attendance_status' => 'absent']);
    $this->post('/workouts', attendanceStart($recovery->id))->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->value('id');
    $this->patchJson('/workouts/'.$id, ['action' => 'partial', 'version' => 1, 'operation' => (string) Str::uuid()])->assertOk();
    $this->assertDatabaseHas('attendance_records', ['attendance_status' => 'recovered', 'recorded_for_date' => '2027-01-04', 'absence_confirmed' => true]);
    $this->assertDatabaseHas('attendance_recoveries', ['recovery_workout_session_id' => $id, 'status' => 'completed', 'recovered_on_date' => '2027-01-05']);
    $this->assertDatabaseCount('workout_sessions', 1);
    $legs = DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-05')->where('is_recovery_slot', false)->value('id');
    $this->post('/calendar/'.$legs.'/attendance', ['date' => '2027-01-05'] + attendanceInput('absent'))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('attendance_records', ['scheduled_session_id' => $legs, 'attendance_status' => 'absent', 'recorded_for_date' => '2027-01-05']);
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.dates', ['2027-01-05'])
        ->where('summary.missed', ['2027-01-04', '2027-01-05']));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('metrics.total', 2)->where('metrics.fulfilled', 1)->where('metrics.onDate', 0)->where('metrics.recovered', 1)->where('week.week_kind', 'habitual'));
});
it('allows cancellation and rebooking but not cancellation once started', function () {
    $this->post($this->url, attendanceInput('absent'));
    $this->post($this->url, attendanceInput('book') + ['destination' => '2027-01-06']);
    $this->post($this->url, attendanceInput('cancel'))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('attendance_records', ['attendance_status' => 'absent']);
    $this->post($this->url, attendanceInput('book') + ['destination' => '2027-01-07'])->assertSessionHasNoErrors();
    $this->travel(3)->days();
    $id = DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-07')->value('id');
    $this->post('/workouts', attendanceStart($id))->assertSessionHasNoErrors();
    $this->post($this->url, attendanceInput('cancel'))->assertSessionHasErrors('attendance');
    $this->assertDatabaseCount('attendance_recoveries', 1);
});
it('links a free workout to only one absence', function () {
    $this->travel(2)->days();
    $this->post($this->url, attendanceInput('absent'));
    $second = DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-05')->value('id');
    $url = '/calendar/'.$second.'/attendance';
    $this->post($url, ['date' => '2027-01-05'] + attendanceInput('absent'));
    $this->post('/workouts', attendanceStart(null));
    $id = DB::table('workout_sessions')->value('id');
    $this->patchJson('/workouts/'.$id, ['action' => 'completed', 'version' => 1, 'operation' => (string) Str::uuid()])->assertOk();
    $record = DB::table('attendance_records')->where('workout_session_id', $id)->value('id');
    $this->post($this->url, attendanceInput('link') + ['record' => $record])->assertSessionHasNoErrors();
    $this->post($url, ['date' => '2027-01-05', 'record' => $record] + attendanceInput('link'))->assertSessionHasErrors('attendance');
    $this->assertDatabaseCount('workout_sessions', 1);
    $this->assertDatabaseCount('attendance_recoveries', 1);
});
it('attributes retrospective work to the original day, never to tomorrow', function () {
    $future = DB::table('scheduled_sessions')->max('id');
    $this->post('/workouts', attendanceStart($future) + ['retrospective' => true])->assertSessionHasErrors('workout');
    $this->travel(3)->days();
    $this->post('/workouts', attendanceStart($this->slot))->assertSessionHasErrors('workout');
    $this->post('/workouts', attendanceStart($this->slot) + ['retrospective' => true])->assertSessionHasNoErrors();
    $id = DB::table('workout_sessions')->value('id');
    $this->patchJson('/workouts/'.$id, ['action' => 'completed', 'version' => 1, 'operation' => (string) Str::uuid()])->assertOk();
    $this->assertDatabaseHas('workout_sessions', ['execution_kind' => 'retrospective', 'duration_seconds' => 0]);
    $this->assertDatabaseHas('attendance_records', ['recorded_for_date' => '2027-01-04', 'attendance_status' => 'present_no_detail']);
});
it('allows only explicit retrospective swaps and measures original dates separately', function () {
    $this->travel(2)->days();
    $week = DB::table('weekly_plans')->orderBy('id')->first();
    $data = ['action' => 'move', 'source' => $this->slot, 'week' => $week->id, 'revision' => $week->revision, 'zone' => 'UTC', 'date' => '2027-01-05'];
    $this->post('/calendar/reschedule', $data)->assertSessionHasErrors('action');
    $this->post('/calendar/reschedule', $data + ['retrospective' => true])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('reschedule_events', ['reason_code' => 'retrospective', 'event_type' => 'swap']);
    $this->post($this->url, ['date' => '2027-01-05'] + attendanceInput('present'))->assertSessionHasNoErrors();
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('metrics.fulfilled', 1)->where('metrics.onDate', 0));
});
it('rejects future dates and access across accounts', function () {
    $id = DB::table('scheduled_sessions')->where('scheduled_date', '2027-01-05')->value('id');
    $this->post('/calendar/'.$id.'/attendance', ['date' => '2027-01-05'] + attendanceInput('absent'))->assertSessionHasErrors('attendance');
    $this->actingAs(User::factory()->create())->post($this->url, attendanceInput('present'))->assertNotFound();
    auth()->logout();
    $this->post($this->url, attendanceInput('absent'))->assertRedirect('/login');
});

it('rejects earlier recovery dates, including unplanned weeks', function () {
    $this->post($this->url, attendanceInput('absent'));
    foreach (['2027-01-04', '2027-01-01', '2027-03-15'] as $date) {
        $this->post($this->url, attendanceInput('book') + ['destination' => $date])->assertSessionHasErrors('attendance');
    }
    $this->assertDatabaseCount('attendance_recoveries', 0);
    $this->assertDatabaseCount('scheduled_sessions', 4);
});
it('can confirm a scheduled recovery without fabricated exercise data', function () {
    $this->post($this->url, attendanceInput('absent'));
    $this->post($this->url, attendanceInput('book') + ['destination' => '2027-01-11']);
    $this->travel(7)->days();
    $id = DB::table('scheduled_sessions')->where('is_recovery_slot', true)->value('id');
    $this->post('/calendar/'.$id.'/attendance', ['date' => '2027-01-11'] + attendanceInput('present'))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('attendance_recoveries', ['status' => 'completed', 'recovery_workout_session_id' => null]);
    $this->assertDatabaseCount('workout_sessions', 0);
    $this->assertDatabaseCount('workout_sets', 0);
    $this->get('/calendar?date=2027-01-04')->assertInertia(fn (Assert $p) => $p->where('metrics.fulfilled', 1)->where('metrics.onDate', 0));
    $this->get('/calendar?date=2027-01-11')->assertInertia(fn (Assert $p) => $p->where('metrics.total', 2)->where('metrics.fulfilled', 0));
});
it('keeps a scheduled recovery intact when a general move is attempted', function () {
    $this->post($this->url, attendanceInput('absent'));
    $this->post($this->url, attendanceInput('book') + ['destination' => '2027-01-06']);
    $week = DB::table('weekly_plans')->orderBy('id')->first();
    $id = DB::table('scheduled_sessions')->where('is_recovery_slot', true)->value('id');
    $this->post('/calendar/reschedule', ['action' => 'move', 'source' => $id, 'date' => '2027-01-07', 'week' => $week->id, 'revision' => $week->revision, 'zone' => 'UTC'])->assertSessionHasErrors('action');
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $id, 'scheduled_date' => '2027-01-06']);
});
it('does not let another account supply a recovery workout', function () {
    $this->post($this->url, attendanceInput('absent'));
    $owner = auth()->user();
    $this->travel(2)->days();
    $this->actingAs(User::factory()->create())->post('/workouts', attendanceStart(null));
    $id = DB::table('workout_sessions')->value('id');
    $this->patchJson('/workouts/'.$id, ['action' => 'completed', 'operation' => (string) Str::uuid(), 'version' => 1])->assertOk();
    $record = DB::table('attendance_records')->where('workout_session_id', $id)->value('id');
    $this->actingAs($owner)->post($this->url, attendanceInput('link') + ['record' => $record])->assertNotFound();
    $this->assertDatabaseCount('attendance_recoveries', 0);
});

it('credits the original plan but only marks attendance on recovery day', function () {
    $this->travel(1)->days();
    $this->post($this->url, attendanceInput('absent'))->assertSessionHasNoErrors();
    $this->post($this->url, attendanceInput('book') + ['destination' => '2027-01-05'])->assertSessionHasNoErrors();
    $slot = DB::table('scheduled_sessions')->where('is_recovery_slot', true)->value('id');
    $this->post('/calendar/'.$slot.'/attendance', ['action' => 'present', 'completion' => 'partial', 'zone' => 'UTC', 'date' => '2027-01-05'])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.visits', 1)->where('summary.partial', 1)->where('summary.extraSessions', 0)->where('summary.plan.total', 2)->where('summary.plan.fulfilled', 1)->where('summary.plan.onDate', 0)->where('summary.plan.recovered', 1)->where('summary.missed', ['2027-01-04']));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->missing('activity.2027-01-04')->where('activity.2027-01-05.sessions', 1));
});
