<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('uses the device week across midnight and shows empty results without a plan', function () {
    $this->travelTo('2027-01-04 01:30:00');
    $this->actingAs(User::factory()->create())->get('/dashboard?zone=America/Santiago')->assertInertia(fn (Assert $p) => $p->where('summary.start', '2026-12-28')->where('summary.end', '2027-01-03')->where('summary.plan.total', 0)->where('summary.visits', 0)->has('summary.dates', 0));
});
test('counts two free sessions on leap day once and limits the year and account', function () {
    $this->travelTo('2028-02-29 11:00:00');
    $this->actingAs(User::factory()->create());
    foreach (['completed', 'partial'] as $action) {
        $this->post('/workouts', ['zone' => 'UTC', 'operation' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $id = DB::table('workout_sessions')->max('id');
        $this->patchJson('/workouts/'.$id, ['action' => $action, 'version' => 1, 'operation' => (string) Str::uuid()])->assertOk();
    }
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.dates', ['2028-02-29'])->where('summary.visits', 2)->where('summary.extraSessions', 2)->where('summary.completed', 1)->where('summary.partial', 1)->where('summary.plan.total', 0)->where('summary.withoutDetail', 2)->where('summary.sets', 0));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->where('activity.2028-02-29.sessions', 2)->where('activity.2028-02-29.sets', 0));
    $this->get('/calendar?date=2027-12-31')->assertInertia(fn (Assert $p) => $p->has('activity', 0));
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('summary.visits', 0)->has('recentLogs', 0));
    $this->get('/calendar')->assertInertia(fn (Assert $p) => $p->has('activity', 0));
});
