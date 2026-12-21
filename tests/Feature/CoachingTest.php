<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function coachingPermissions(array $overrides = []): array
{
    return $overrides + ['action' => 'accept', 'view_calendar' => true, 'view_history' => true, 'propose_plans' => true];
}

function coachingInvitation(User $coach, User $athlete): int
{
    test()->actingAs($coach)->post('/coaching/invitations', ['code' => $athlete->coaching_code])->assertSessionHasNoErrors();

    return DB::table('coaching_links')->where('coach_id', $coach->id)->latest('id')->value('id');
}

/** @return array{int, int} */
function coachingPlan(User $owner, string $name, bool $schedule = false): array
{
    test()->actingAs($owner)->post('/exercises', [
        'name' => 'Press', 'primary' => 1, 'equipment' => [1], 'type' => 'strength',
        'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg', 'variants' => ['Inclinado'],
    ])->assertSessionHasNoErrors();
    $exercise = DB::table('exercises')->where('user_id', $owner->id)->value('id');
    $variant = DB::table('exercise_variants')->where('user_id', $owner->id)->value('id');
    test()->post('/routines', ['name' => $name, 'split' => 'PPL', 'base' => 0, 'sessions' => [
        ['name' => 'Push', 'rows' => [['exercise' => $exercise, 'variant' => $variant, 'sets' => 2, 'min' => 8, 'weight' => 50, 'unit' => 'kg', 'distance_unit' => 'km']]],
    ]])->assertSessionHasNoErrors();
    $version = DB::table('routine_versions')->where('user_id', $owner->id)->latest('id')->first();
    if ($schedule) {
        $template = DB::table('session_templates')->where('routine_version_id', $version->id)->value('id');
        test()->post('/calendar/weeks', [
            'start' => '2027-01-04', 'zone' => 'UTC', 'count' => 1, 'weeks' => 1, 'scope' => 'new', 'revision' => 0,
            'day' => 0, 'routine' => $version->routine_id, 'mode' => 'weekly_fixed', 'distribution' => 'custom',
            'days' => [[], [['template' => $template]], [], [], [], [], []],
        ])->assertSessionHasNoErrors();
    }

    return [$version->routine_id, $version->id];
}

beforeEach(function () {
    $this->travelTo('2027-01-04 12:00:00');
    $this->coach = User::factory()->create(['name' => 'Entrenador']);
    $this->athlete = User::factory()->create(['name' => 'Deportista']);
    $this->other = User::factory()->create();
});

it('binds an ID invitation to its recipient and limits access to consent', function () {
    expect($this->coach->coaching_code)->not->toBe($this->athlete->coaching_code);
    $this->actingAs($this->athlete)->get('/coaching')->assertInertia(fn (Assert $p) => $p
        ->where('code', $this->athlete->coaching_code)->missing('auth.user.coaching_code'));
    [, $version] = coachingPlan($this->athlete, 'Plan privado', schedule: true);
    $this->post('/workouts', ['slot' => null, 'zone' => 'UTC', 'operation' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $workout = DB::table('workout_sessions')->sole()->id;
    $this->patchJson('/workouts/'.$workout, ['action' => 'completed', 'version' => 1, 'operation' => (string) Str::uuid()])->assertOk();
    $link = coachingInvitation($this->coach, $this->athlete);
    coachingInvitation($this->coach, $this->athlete);
    $this->assertDatabaseCount('coaching_links', 1);
    $this->get('/coaching/athletes/'.$link)->assertNotFound();
    $this->actingAs($this->other)->patch('/coaching/links/'.$link, coachingPermissions())->assertNotFound();
    $this->actingAs($this->athlete)->get('/coaching')->assertInertia(fn (Assert $p) => $p->has('invitations', 1));
    $this->patch('/coaching/links/'.$link, coachingPermissions(['view_history' => false, 'propose_plans' => false]))->assertSessionHasNoErrors();
    $this->actingAs($this->coach)->get('/coaching/athletes/'.$link)->assertOk()->assertInertia(fn (Assert $p) => $p
        ->has('agenda', 1)->where('history', null)->has('routines', 0)->where('permissions.propose', false));
    $this->post('/coaching/links/'.$link.'/proposals', ['kind' => 'routine', 'version' => $version])->assertForbidden();
    $this->get('/history?workout='.$workout)->assertNotFound();
    $this->actingAs($this->other)->get('/coaching/athletes/'.$link)->assertNotFound();

    $this->actingAs($this->athlete)->patch('/coaching/links/'.$link, coachingPermissions([
        'action' => 'permissions', 'view_calendar' => false, 'view_history' => true, 'propose_plans' => false,
    ]))->assertSessionHasNoErrors();
    $this->actingAs($this->coach)->get('/coaching/athletes/'.$link)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $p) => $p->has('agenda', 0)->has('history.items', 1)->where('history.items.0.id', $workout));
    $this->actingAs($this->athlete)->delete('/coaching/links/'.$link)->assertRedirect('/coaching');
    $this->actingAs($this->coach)->get('/coaching/athletes/'.$link)->assertNotFound();
    $this->actingAs($this->athlete)->get('/history?workout='.$workout)->assertOk();
});

it('lets a future verified account accept the invitation for its own email', function () {
    $email = 'futuro@example.test';
    $this->actingAs($this->coach)->post('/coaching/invitations', ['email' => 'Futuro@example.test'])->assertSessionHasNoErrors();
    $link = DB::table('coaching_links')->sole();
    expect($link->athlete_id)->toBeNull();
    $this->actingAs($this->other)->patch('/coaching/links/'.$link->id, coachingPermissions())->assertNotFound();
    $new = User::factory()->unverified()->create(['email' => $email]);
    $this->actingAs($new)->patch('/coaching/links/'.$link->id, coachingPermissions())->assertRedirect(route('verification.notice'));
    $new->markEmailAsVerified();
    $this->actingAs($new)->get('/coaching')->assertInertia(fn (Assert $p) => $p->has('invitations', 1));
    $this->patch('/coaching/links/'.$link->id, coachingPermissions())->assertSessionHasNoErrors();
    $this->assertDatabaseHas('coaching_links', ['id' => $link->id, 'athlete_id' => $new->id, 'status' => 'active']);
    $this->post('/coaching/invitations', ['code' => $this->coach->coaching_code])->assertSessionHasNoErrors();
    $this->get('/coaching')->assertInertia(fn (Assert $p) => $p->has('sent', 1)->has('coaches', 1));
});

it('rejects expired invites and self invitations', function () {
    $this->actingAs($this->coach)->post('/coaching/invitations', ['code' => $this->coach->coaching_code])->assertSessionHasErrors('code');
    $link = coachingInvitation($this->coach, $this->athlete);
    $this->travel(8)->days();
    $this->actingAs($this->athlete)->get('/coaching')->assertInertia(fn (Assert $p) => $p->has('invitations', 0));
    $this->patch('/coaching/links/'.$link, coachingPermissions())->assertConflict();
    $this->assertDatabaseHas('coaching_links', ['id' => $link, 'status' => 'pending']);
});

it('freezes a routine proposal and creates an independent draft only on athlete approval', function () {
    [$routine, $version] = coachingPlan($this->coach, 'Fuerza del entrenador');
    [, $outside] = coachingPlan($this->other, 'Ajena');
    $link = coachingInvitation($this->coach, $this->athlete);
    $this->actingAs($this->athlete)->patch('/coaching/links/'.$link, coachingPermissions())->assertSessionHasNoErrors();
    $url = '/coaching/links/'.$link.'/proposals';
    $this->actingAs($this->coach)->post($url, ['kind' => 'routine', 'version' => $outside])->assertNotFound();
    $this->post($url, ['kind' => 'routine', 'version' => $version])->assertSessionHasNoErrors();
    $proposal = DB::table('coaching_proposals')->sole()->id;
    $this->patch($url.'/'.$proposal, ['action' => 'accept'])->assertNotFound();
    $this->assertDatabaseMissing('routines', ['user_id' => $this->athlete->id]);
    $this->patch('/routines/'.$routine, ['action' => 'archive'])->assertSessionHasNoErrors();
    $this->actingAs($this->athlete)->get('/coaching')->assertInertia(fn (Assert $p) => $p
        ->where('proposals.0.sessions.0.rows.0.variant', 'Inclinado')->where('proposals.0.sessions.0.rows.0.weight', 50));
    $this->patch($url.'/'.$proposal, ['action' => 'accept'])->assertSessionHasNoErrors();
    $this->patch($url.'/'.$proposal, ['action' => 'accept'])->assertConflict();
    $owned = DB::table('routines')->where('user_id', $this->athlete->id)->sole();
    expect($owned->status)->toBe('draft');
    $exercise = DB::table('exercises')->where('user_id', $this->athlete->id)->sole();
    $this->assertDatabaseHas('template_exercises', ['user_id' => $this->athlete->id, 'exercise_id' => $exercise->id, 'target_weight_milli' => 50000]);
    $this->assertDatabaseMissing('weekly_plans', ['user_id' => $this->athlete->id]);
    $this->delete('/coaching/links/'.$link)->assertRedirect();
    $this->assertDatabaseHas('routines', ['id' => $owned->id, 'user_id' => $this->athlete->id]);
});

it('applies only approved current agenda proposals and cancels pending items on permission removal', function () {
    coachingPlan($this->athlete, 'Agenda', schedule: true);
    $slot = DB::table('scheduled_sessions')->sole();
    $link = coachingInvitation($this->coach, $this->athlete);
    $this->actingAs($this->athlete)->patch('/coaching/links/'.$link, coachingPermissions())->assertSessionHasNoErrors();
    $url = '/coaching/links/'.$link.'/proposals';
    $data = ['kind' => 'move', 'source' => $slot->id, 'date' => '2027-01-06'];
    $this->actingAs($this->coach)->post($url, $data)->assertSessionHasNoErrors();
    $this->post($url, ['date' => '2027-01-07'] + $data)->assertSessionHasNoErrors();
    $ids = DB::table('coaching_proposals')->orderBy('id')->pluck('id');
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $slot->id, 'scheduled_date' => '2027-01-05']);
    $this->actingAs($this->athlete)->patch($url.'/'.$ids[0], ['action' => 'accept'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $slot->id, 'scheduled_date' => '2027-01-06']);
    $this->patch($url.'/'.$ids[1], ['action' => 'accept'])->assertSessionHasErrors('action');
    $this->patch('/coaching/links/'.$link, coachingPermissions(['action' => 'permissions', 'view_calendar' => false]))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('coaching_proposals', ['id' => $ids[1], 'status' => 'cancelled']);
    $this->actingAs($this->coach)->get('/coaching/athletes/'.$link)->assertInertia(fn (Assert $p) => $p->has('agenda', 0)->has('sent', 0));
    $this->post($url, $data)->assertForbidden();
});
