<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function planPayload(): array
{
    $row = ['exercise' => DB::table('exercises')->value('id'), 'variant' => DB::table('exercise_variants')->value('id'), 'sets' => 3, 'min' => 8, 'max' => 12, 'weight' => 50.125, 'unit' => 'kg', 'distance_unit' => 'km', 'rest' => 90];

    return ['base' => 0, 'name' => 'PPL', 'split' => 'PPL', 'goal' => 'Ganar fuerza', 'sessions' => [
        ['name' => 'Push A', 'rows' => [$row]],
        ['name' => 'Push B', 'rows' => [['min' => 4, 'max' => 6, 'weight' => 80] + $row]],
    ]];
}
beforeEach(function () {
    $this->actingAs(User::factory()->create())->post('/exercises', ['name' => 'Press banca', 'type' => 'strength', 'primary' => 1, 'equipment' => [1], 'variants' => ['Inclinado'], 'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg'])->assertSessionHasNoErrors();
});
it('keeps separate targets and ordered sets across templates', function () {
    $this->post('/routines', planPayload())->assertSessionHasNoErrors();
    $this->assertDatabaseCount('template_sets', 6);
    expect(DB::table('template_exercises')->orderBy('id')->pluck('target_weight_milli')->all())->toBe([50125, 80000]);
    $this->get('/routines')->assertInertia(fn (Assert $p) => $p->component('Routines')->has('plans', 1)->where('musclesByExercise.1.0.slug', 'pecho')->where('musclesByExercise.1.0.role', 'primary')->where('plans.0.versions.0.snapshot.sessions.1.rows.0.min', 4)->where('catalog.0.variants.0.name', 'Inclinado'));
});
it('publishes immutable versions and rejects stale saves', function () {
    $this->post('/routines', planPayload());
    $id = DB::table('routines')->value('id');
    $change = planPayload();
    $change['base'] = 1;
    $change['sessions'][0]['rows'][0]['weight'] = 60;
    $this->put("/routines/$id", $change)->assertSessionHasNoErrors();
    $this->put("/routines/$id", $change)->assertSessionHasErrors('base');
    $this->put("/routines/$id", ['source' => 1, 'base' => 2] + planPayload())->assertSessionHasNoErrors();
    $this->assertDatabaseCount('routine_versions', 3);
    expect(DB::table('template_exercises')->orderBy('id')->pluck('target_weight_milli')->all())->toBe([50125, 80000, 60000, 80000, 50125, 80000]);
    $this->assertDatabaseHas('routine_versions', ['version_number' => 3, 'source_version_id' => DB::table('routine_versions')->where('version_number', 1)->value('id')]);
});
it('replaces the main routine only when the next one activates', function () {
    foreach (['A', 'B'] as $name) {
        $this->post('/routines', ['name' => $name] + planPayload());
        $id = DB::table('routines')->where('name', $name)->value('id');
        if ($name === 'B') {
            $this->assertDatabaseHas('routines', ['name' => 'A', 'is_main' => true]);
        }
        $this->patch("/routines/$id", ['action' => 'activate'])->assertSessionHasNoErrors();
    }
    $this->assertDatabaseHas('routines', ['name' => 'A', 'status' => 'ended', 'is_main' => false]);
    $this->assertDatabaseHas('routines', ['name' => 'B', 'status' => 'active', 'is_main' => true]);
    $this->patch("/routines/$id", ['action' => 'archive'])->assertRedirect();
    $this->assertDatabaseHas('routines', ['name' => 'B', 'status' => 'archived', 'is_main' => false]);
    $this->patch("/routines/$id", ['action' => 'restore'])->assertRedirect();
    $this->assertDatabaseHas('routines', ['name' => 'B', 'status' => 'draft']);
    $this->assertDatabaseCount('routine_versions', 2);
});
it('does not expose plans or allow cross-account references', function () {
    $data = planPayload();
    $this->post('/routines', $data);
    $id = DB::table('routines')->value('id');
    $this->actingAs(User::factory()->create())->get('/routines')->assertInertia(fn (Assert $p) => $p->has('plans', 0)->has('catalog', 0)->has('musclesByExercise', 0));
    $this->post('/routines', $data)->assertSessionHasErrors('sessions');
    $this->put("/routines/$id", $data)->assertNotFound();
    $this->patch("/routines/$id", ['action' => 'archive'])->assertNotFound();
    $this->assertDatabaseCount('routine_versions', 1);
});
it('saves empty or future drafts without activating them', function (array $overrides) {
    $this->post('/routines', $overrides + planPayload())->assertSessionHasNoErrors();
    $id = DB::table('routines')->value('id');
    $this->patch("/routines/$id", ['action' => 'activate'])->assertSessionHasErrors('action');
    $this->assertDatabaseHas('routines', ['status' => 'draft']);
})->with([[['sessions' => [['name' => 'Pull', 'rows' => []]]]], [['starts_on' => '2099-01-01']], [['ends_on' => '2000-01-01']]]);
it('rejects broken targets and inconsistent periods', function () {
    $data = planPayload();
    $this->post('/routines', ['starts_on' => '2030-01-01', 'ends_on' => '2029-01-01'] + $data)->assertSessionHasErrors('ends_on');
    $data['sessions'][0]['rows'][0]['max'] = 3;
    $this->post('/routines', $data)->assertSessionHasErrors('sessions.0.rows.0.max');
    $this->assertDatabaseCount('routines', 0);
});
it('rolls back changes if an exercise is no longer available', function () {
    $data = planPayload();
    $this->post('/routines', $data);
    $id = DB::table('routines')->value('id');
    DB::table('exercises')->update(['is_archived' => true]);
    $this->put("/routines/$id", ['base' => 1] + $data)->assertSessionHasErrors('sessions');
    $this->patch("/routines/$id", ['action' => 'activate'])->assertSessionHasErrors('action');
    $this->assertDatabaseHas('routine_versions', ['status' => 'published', 'version_number' => 1]);
    $this->assertDatabaseCount('template_sets', 6);
});

it('excludes archived sessions from activation and expires only after the final day', function () {
    $data = planPayload();
    $data['ends_on'] = now('UTC')->toDateString();
    $data['sessions'][1] = ['name' => 'Opcional', 'archived' => true, 'rows' => []];
    $this->post('/routines', $data)->assertSessionHasNoErrors();
    $id = DB::table('routines')->value('id');
    $this->patch("/routines/$id", ['action' => 'activate'])->assertSessionHasNoErrors();
    $this->artisan('routines:expire')->assertSuccessful();
    $this->assertDatabaseHas('routines', ['id' => $id, 'status' => 'active']);
    $this->travel(1)->days();
    $this->artisan('routines:expire')->assertSuccessful();
    $this->assertDatabaseHas('routines', ['id' => $id, 'status' => 'ended', 'is_main' => false]);
});
it('requires a usable session before activation', function () {
    $data = planPayload();
    $data['sessions'] = [['archived' => true] + $data['sessions'][0]];
    $this->post('/routines', $data)->assertSessionHasNoErrors();
    $id = DB::table('routines')->value('id');
    $this->patch("/routines/$id", ['action' => 'activate'])->assertSessionHasErrors('action');
});
it('rejects a variant of a different exercise', function () {
    $data = planPayload();
    $this->post('/exercises', ['name' => 'Otro', 'type' => 'strength', 'primary' => 1, 'equipment' => [1], 'tracking_mode' => 'reps'])->assertSessionHasNoErrors();
    $data['sessions'][0]['rows'][0]['exercise'] = DB::table('exercises')->max('id');
    $this->post('/routines', $data)->assertSessionHasErrors('sessions');
    $this->assertDatabaseCount('routines', 0);
});

it('offers all seven starter divisions and imports their exercises only for the owner', function () {
    $owner = auth()->id();
    $this->get('/routines')->assertInertia(fn (Assert $p) => $p->has('starters', 7)
        ->has('starters.Arnold Split', 3)->has('starters.Bro Split', 5)->has('starters.PPL + Upper/Lower', 5));
    foreach (['Arnold Split', 'Bro Split', 'PPL + Upper/Lower'] as $division) {
        $this->post('/routines/starters', ['division' => $division])->assertSessionHasNoErrors();
    }
    expect(DB::table('exercises')->where('user_id', $owner)->count())->toBe(18);
    $this->post('/routines/starters', ['division' => 'Bro Split'])->assertSessionHasNoErrors();
    expect(DB::table('exercises')->where('user_id', $owner)->count())->toBe(18);
    $this->assertDatabaseCount('routines', 0);
    $this->actingAs(User::factory()->create())->get('/routines')->assertInertia(fn (Assert $p) => $p->has('catalog', 0));
});

it('leaves the catalog unchanged when a suggested exercise is unavailable', function () {
    $this->post('/routines/starters', ['division' => 'Full body'])->assertSessionHasNoErrors();
    $id = DB::table('exercises')->where('name', 'Press de banca')->value('id');
    $this->patch("/exercises/$id/archive", ['is_archived' => true])->assertSessionHasNoErrors();
    $count = DB::table('exercises')->count();
    $this->post('/routines/starters', ['division' => 'Arnold Split'])->assertSessionHasErrors('division');
    $this->assertDatabaseCount('exercises', $count);
    $this->assertDatabaseHas('exercises', ['id' => $id, 'is_archived' => true]);
});

it('activates only the due automatic routine in the athlete timezone', function () {
    $this->travelTo('2027-01-03 12:00:00');
    auth()->user()->preferences()->create(['timezone' => 'America/Santiago']);
    $this->post('/routines', ['name' => 'Actual'] + planPayload())->assertSessionHasNoErrors();
    $previous = DB::table('routines')->where('name', 'Actual')->value('id');
    $this->patch("/routines/$previous", ['action' => 'activate'])->assertSessionHasNoErrors();
    $this->post('/routines', ['name' => 'Manual', 'starts_on' => '2027-01-04'] + planPayload())->assertSessionHasNoErrors();
    $this->post('/routines', ['name' => 'Sin inicio', 'auto_activate' => true] + planPayload())->assertSessionHasErrors('starts_on');
    $this->post('/routines', ['name' => 'Automática', 'auto_activate' => true, 'starts_on' => '2027-01-04'] + planPayload())->assertSessionHasNoErrors();
    $this->travelTo('2027-01-04 01:00:00');
    $this->artisan('routines:expire')->assertSuccessful();
    $this->assertDatabaseHas('routines', ['id' => $previous, 'status' => 'active']);
    $this->travelTo('2027-01-04 04:00:00');
    $this->artisan('routines:expire')->assertSuccessful();
    $this->artisan('routines:expire')->assertSuccessful();
    $this->assertDatabaseHas('routines', ['name' => 'Manual', 'status' => 'draft']);
    $this->assertDatabaseHas('routines', ['name' => 'Automática', 'status' => 'active', 'auto_activate' => false]);
    $this->assertDatabaseHas('routines', ['id' => $previous, 'status' => 'ended']);
    expect(DB::table('routines')->where('is_main', true)->count())->toBe(1);
});

it('extends a finished routine without rewriting the planned snapshots or replacing the active routine', function () {
    $this->travelTo('2027-01-04 12:00:00');
    $this->post('/routines', ['name' => 'Bloque anterior', 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-10'] + planPayload())->assertSessionHasNoErrors();
    $id = DB::table('routines')->value('id');
    $template = DB::table('session_templates')->min('id');
    $this->post('/calendar/weeks', [
        'start' => '2027-01-04', 'zone' => 'UTC', 'count' => 1, 'weeks' => 1, 'scope' => 'new', 'revision' => 0,
        'day' => 0, 'routine' => $id, 'mode' => 'weekly_fixed', 'distribution' => 'custom',
        'days' => [[['template' => $template]], [], [], [], [], [], []],
    ])->assertSessionHasNoErrors();
    $stored = DB::table('scheduled_sessions')->sole();
    $this->patch("/routines/$id", ['action' => 'activate'])->assertSessionHasNoErrors();
    $this->travel(7)->days();
    $this->artisan('routines:expire')->assertSuccessful();
    $this->post('/routines', ['name' => 'Principal actual'] + planPayload())->assertSessionHasNoErrors();
    $main = DB::table('routines')->where('name', 'Principal actual')->value('id');
    $this->patch("/routines/$main", ['action' => 'activate'])->assertSessionHasNoErrors();
    $this->patch("/routines/$id", ['action' => 'extend', 'base' => 1, 'ends_on' => '2027-01-31'])->assertSessionHasNoErrors();
    $this->patch("/routines/$id", ['action' => 'extend', 'base' => 1, 'ends_on' => '2027-02-28'])->assertSessionHasErrors('ends_on');
    $this->assertDatabaseHas('routines', ['id' => $id, 'status' => 'draft', 'is_main' => false, 'ends_on' => '2027-01-31']);
    $this->assertDatabaseHas('routines', ['id' => $main, 'status' => 'active']);
    expect(DB::table('routine_versions')->where('routine_id', $id)->count())->toBe(2);
    $this->assertDatabaseHas('scheduled_sessions', ['id' => $stored->id, 'snapshot' => $stored->snapshot, 'routine_version_id' => $stored->routine_version_id]);
});

it('opens performance for an owned exercise with no completed series', function () {
    $exercise = DB::table('exercises')->sole();
    $variant = DB::table('exercise_variants')->sole();
    $selection = $exercise->id.':'.$variant->id;
    $this->get('/progress/exercises?series='.$selection)->assertInertia(fn (Assert $page) => $page
        ->component('ExercisePerformance')->where('selection', $selection)
        ->where('choices.0.name', 'Press banca · Inclinado')->has('groups', 0));
    $this->actingAs(User::factory()->create())->get('/progress/exercises?series='.$selection)->assertNotFound();
});
