<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function catalogPayload(): array
{
    return ['name' => 'Curl de bíceps', 'type' => 'strength', 'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg', 'primary' => 4, 'secondary' => [6], 'equipment' => [1, 2], 'variants' => ['Martillo', 'Alterno'], 'notes' => 'Controlar la bajada'];
}

it('protects catalog endpoints', function () {
    $this->get('/exercises')->assertRedirect('/login');
    $this->post('/exercises', catalogPayload())->assertRedirect('/login');
});
it('saves a private exercise with groups equipment and variants', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post('/exercises', catalogPayload())->assertSessionHasNoErrors();
    $this->assertDatabaseHas('exercises', ['user_id' => $user->id, 'normalized_name' => 'curl de biceps', 'supports_weight' => 1]);
    $this->get('/exercises')->assertInertia(fn (Assert $p) => $p->component('Exercises')->has('items', 1)->where('items.0.primary', 4)->where('items.0.secondary', [6])->has('items.0.equipment', 2)->where('items.0.variants.0', 'Martillo'));
});
it('isolates reads and writes by owner', function () {
    $this->actingAs(User::factory()->create())->post('/exercises', catalogPayload());
    $id = DB::table('exercises')->value('id');
    $this->actingAs(User::factory()->create())->get('/exercises')->assertInertia(fn (Assert $p) => $p->has('items', 0));
    $this->put("/exercises/$id", catalogPayload())->assertNotFound();
    $this->patch("/exercises/$id/archive", ['is_archived' => true])->assertNotFound();
    $this->post('/exercises', catalogPayload())->assertSessionHasNoErrors();
    $this->assertDatabaseCount('exercises', 2);
});
it('updates metrics and preserves historical variant identities', function () {
    $this->actingAs(User::factory()->create())->post('/exercises', catalogPayload());
    $id = DB::table('exercises')->value('id');
    $variant = DB::table('exercise_variants')->where('name', 'Martillo')->value('id');
    $this->put("/exercises/$id", ['variants' => [], 'tracking_mode' => 'distance_duration', 'equipment' => [3], 'secondary' => []] + catalogPayload())->assertSessionHasNoErrors();
    $this->assertDatabaseHas('exercises', ['supports_duration' => 1, 'supports_distance' => 1, 'supports_weight' => 0, 'supports_reps' => 0, 'default_weight_unit' => null]);
    $this->assertDatabaseCount('exercise_equipment', 1);
    $this->assertDatabaseCount('exercise_muscle_group', 1);
    $this->assertSoftDeleted('exercise_variants', ['id' => $variant]);
    $this->put("/exercises/$id", catalogPayload())->assertSessionHasNoErrors();
    $this->assertDatabaseHas('exercise_variants', ['id' => $variant, 'deleted_at' => null]);
});
it('archives restores and protects normalized names', function () {
    $this->actingAs(User::factory()->create())->post('/exercises', catalogPayload());
    $id = DB::table('exercises')->value('id');
    $this->patch("/exercises/$id/archive", ['is_archived' => true])->assertRedirect();
    $this->put("/exercises/$id", catalogPayload())->assertNotFound();
    $this->post('/exercises', ['name' => ' CURL  de biceps '] + catalogPayload())->assertSessionHasErrors('name');
    $this->patch("/exercises/$id/archive", ['is_archived' => false])->assertRedirect();
    $this->assertDatabaseHas('exercises', ['id' => $id, 'is_archived' => false]);
});
it('rejects inconsistent inputs without partial writes', function (array $changes, string $key) {
    $this->actingAs(User::factory()->create())->post('/exercises', $changes + catalogPayload())->assertSessionHasErrors($key);
    $this->assertDatabaseCount('exercises', 0);
})->with([
    [['secondary' => [4]], 'secondary.0'], [['equipment' => [999]], 'equipment.0'], [['variants' => ['A', 'a']], 'variants'], [['default_weight_unit' => 'g'], 'default_weight_unit'], [['tracking_mode' => 'bad'], 'tracking_mode'],
]);

it('stores multiple prime movers and stabilizers without overlapping roles', function () {
    $this->actingAs(User::factory()->create());
    $this->post('/exercises', ['additional_primary' => [5], 'stabilizers' => [11]] + catalogPayload())->assertSessionHasNoErrors();
    $this->get('/exercises')->assertInertia(fn (Assert $p) => $p->where('items.0.additional_primary', [5])->where('items.0.stabilizers', [11])->where('items.0.secondary', [6]));
    $this->post('/exercises', ['name' => 'Otro', 'stabilizers' => [6]] + catalogPayload())->assertSessionHasErrors('primary');
    $this->assertDatabaseCount('exercises', 1);
});

it('keeps a personal copy attached to its exact global revision without publishing it to others', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post('/exercises', catalogPayload())->assertSessionHasNoErrors();
    $entry = ['slug' => 'demo', 'name' => 'Demo', 'type' => 'strength', 'tracking_mode' => 'weight_reps', 'sources' => '[]'];
    $id = DB::table('library_exercises')->insertGetId(['revision' => 1] + $entry);
    DB::table('exercise_library_links')->insert(['exercise_id' => DB::table('exercises')->value('id'), 'library_exercise_id' => $id]);
    DB::table('library_exercises')->insert(['revision' => 2] + $entry);
    $this->assertDatabaseHas('exercise_library_links', ['library_exercise_id' => $id]);
    $this->actingAs(User::factory()->create())->get('/exercises')->assertInertia(fn (Assert $p) => $p->has('items', 0));
    $this->actingAs($owner)->get('/exercises')->assertInertia(fn (Assert $p) => $p->where('items.0.name', 'Curl de bíceps'));
});
