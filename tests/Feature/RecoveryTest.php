<?php

use App\Models\User;
use App\Queries\RecoveryDiary;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function recoveryDay(array $overrides = []): array
{
    return $overrides + ['id' => null, 'revision' => 0, 'day' => '2027-01-12', 'zone' => 'UTC'];
}

beforeEach(function () {
    $this->travelTo('2027-01-12 12:00:00');
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);
});

it('summarizes the seven days ending at the selected date using only recorded values', function () {
    foreach ([
        ['day' => '2027-01-05', 'sleepHours' => 12, 'energy' => 1],
        ['day' => '2027-01-06', 'sleepHours' => '7,50', 'sleepQuality' => 4, 'energy' => 2],
        ['day' => '2027-01-10', 'sleepQuality' => 2, 'fatigue' => 5],
        ['day' => '2027-01-12', 'sleepHours' => 0, 'energy' => 4, 'fatigue' => 1, 'notes' => 'Día de prueba'],
    ] as $data) {
        $this->put('/recovery/entry', recoveryDay($data))->assertSessionHasNoErrors();
    }
    $this->get('/recovery')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertInertia(fn (Assert $p) => $p
        ->component('Recovery')->where('start', '2027-01-06')->where('day', '2027-01-12')
        ->has('week', 3)->where('week.1.sleepHours', null)->where('entry.notes', 'Día de prueba')
        ->where('summary.sleepHours.count', 2)->where('summary.sleepHours.average', 3.75)
        ->where('summary.sleepQuality.count', 2)->where('summary.sleepQuality.average', 3)
        ->where('summary.energy.count', 2)->where('summary.energy.average', 3)
        ->where('summary.fatigue.count', 2)->where('summary.fatigue.average', 3)
        ->where('recent.3', '2027-01-05'));
    $this->get('/recovery?date=2027-01-05')->assertInertia(fn (Assert $p) => $p
        ->has('week', 1)->where('summary.sleepHours.average', 12)->where('summary.fatigue.count', 0)->where('summary.fatigue.average', null));
});

it('corrects a single record, blocks stale edits and protects a replacement after deletion', function () {
    $this->put('/recovery/entry', recoveryDay(['sleepHours' => 8]))->assertSessionHasNoErrors();
    $item = DB::table('recovery_entries')->sole();
    $this->put('/recovery/entry', recoveryDay(['energy' => 4]))->assertSessionHasErrors('entry');
    $this->put('/recovery/entry', recoveryDay(['id' => $item->id, 'revision' => 1, 'sleepHours' => '7,25', 'energy' => 3]))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('recovery_entries', 1);
    $this->assertDatabaseHas('recovery_entries', ['id' => $item->id, 'revision' => 2, 'sleep_hundredths' => 725, 'energy' => 3]);
    $this->delete('/recovery/entries/'.$item->id, ['revision' => 1])->assertSessionHasErrors('entry');
    $this->delete('/recovery/entries/'.$item->id, ['revision' => 2])->assertSessionHasNoErrors();
    $this->get('/recovery')->assertInertia(fn (Assert $p) => $p->where('entry', null)->has('week', 0)->where('summary.sleepHours.average', null));

    $this->put('/recovery/entry', recoveryDay(['fatigue' => 1]))->assertSessionHasNoErrors();
    $new = DB::table('recovery_entries')->sole();
    expect($new->id)->not->toBe($item->id);
    $this->put('/recovery/entry', recoveryDay(['id' => $item->id, 'revision' => 1, 'fatigue' => 5]))->assertSessionHasErrors('entry');
    $this->assertDatabaseHas('recovery_entries', ['id' => $new->id, 'fatigue' => 1]);
});

it('validates hours, scales, notes and the account local date', function () {
    $this->owner->preferences()->create(['timezone' => 'America/Santiago']);
    $this->travelTo('2027-01-13 01:30:00');
    $this->put('/recovery/entry', recoveryDay(['day' => '2027-01-13', 'energy' => 3]))->assertSessionHasErrors('day');
    $this->put('/recovery/entry', recoveryDay(['notes' => 'Solo nota']))->assertSessionHasErrors('sleepHours');
    $this->put('/recovery/entry', recoveryDay([
        'sleepHours' => '24,1', 'energy' => 6, 'fatigue' => 0, 'sleepQuality' => 1.5, 'notes' => str_repeat('x', 501),
    ]))->assertSessionHasErrors(['sleepHours', 'energy', 'fatigue', 'sleepQuality', 'notes']);
    $this->put('/recovery/entry', recoveryDay(['sleepHours' => '7,125']))->assertSessionHasErrors('sleepHours');
    $this->put('/recovery/entry', recoveryDay(['sleepQuality' => 5]))->assertSessionHasNoErrors();
    $this->get('/recovery?zone=UTC')->assertInertia(fn (Assert $p) => $p
        ->where('today', '2027-01-12')->where('zone', 'America/Santiago')->where('entry.sleepHours', null)->where('entry.sleepQuality', 5));
});

it('keeps recovery data private from another account, including a linked coach', function () {
    $this->put('/recovery/entry', recoveryDay(['energy' => 5, 'notes' => 'Privado']))->assertSessionHasNoErrors();
    $id = DB::table('recovery_entries')->sole()->id;
    $coach = User::factory()->create();
    $this->actingAs($coach)->post('/coaching/invitations', ['code' => $this->owner->coaching_code])->assertSessionHasNoErrors();
    $link = DB::table('coaching_links')->sole()->id;
    $this->actingAs($this->owner)->patch('/coaching/links/'.$link, [
        'action' => 'accept', 'view_calendar' => true, 'view_history' => true, 'propose_plans' => true,
    ])->assertSessionHasNoErrors();
    $this->actingAs($coach)->get('/coaching/athletes/'.$link)->assertDontSee('Privado');
    $this->get('/recovery')->assertInertia(fn (Assert $p) => $p->where('entry', null)->has('week', 0)->has('recent', 0));
    $this->put('/recovery/entry', recoveryDay(['id' => $id, 'revision' => 1, 'energy' => 1]))->assertSessionHasErrors('entry');
    $this->delete('/recovery/entries/'.$id, ['revision' => 1])->assertNotFound();
    $this->assertDatabaseHas('recovery_entries', ['id' => $id, 'user_id' => $this->owner->id, 'energy' => 5]);
});

it('uses encrypted history for HTTPS and still serves the local HTTP page', function () {
    $this->get('http://localhost/recovery')->assertViewHas('page', fn ($page) => ! isset($page['encryptHistory']));
    $this->get('https://localhost/recovery')->assertViewHas('page', fn ($page) => $page['encryptHistory'] === true);
});

it('shows the sleep goal on Inicio and preserves the goal timeline', function () {
    $this->put('/recovery/goal', ['hours' => 8])->assertSessionHasNoErrors();
    $this->put('/recovery/entry', recoveryDay(['sleepHours' => '6,5']))->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('sleepToday.value', 6.5)->where('sleepToday.goal', 8));
    $this->travel(1)->days();
    $this->put('/recovery/goal', ['hours' => '7,5'])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('sleepToday.value', 0)->where('sleepToday.goal', 7.5));
    expect(app(RecoveryDiary::class)->goal($this->owner->id, '2027-01-12'))->toBe(8.0);
    $this->put('/recovery/goal', ['hours' => null])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('sleepToday.goal', null));
    $this->actingAs(User::factory()->create())->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p->where('sleepToday.value', 0)->where('sleepToday.goal', null));
});
