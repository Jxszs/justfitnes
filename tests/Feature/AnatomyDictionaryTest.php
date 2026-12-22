<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('installs anatomical entries with traceable groups and direct subdivisions', function () {
    $groups = DB::table('anatomy_sections')->get();
    expect($groups)->toHaveCount(23);
    foreach ($groups as $group) {
        expect($group->source)->toStartWith('https://');
    }
    $nodes = DB::table('anatomy_nodes')->get()->keyBy('id');
    expect($nodes->where('level', 'muscle'))->toHaveCount(154);
    expect($nodes->where('level', 'region'))->toHaveCount(109);
    foreach ($nodes as $node) {
        if ($node->level === 'muscle') {
            expect($node->parent_id)->toBeNull();
        } else {
            $parent = $nodes->get($node->parent_id);
            expect($parent->level)->toBe('muscle')->and($parent->muscle_group_id)->toBe($node->muscle_group_id);
        }
    }
    foreach (['pectoral-mayor' => 3, 'deltoides' => 3, 'triceps-braquial' => 3, 'trapecio' => 3, 'biceps-femoral' => 2, 'gastrocnemio' => 2] as $slug => $count) {
        expect($nodes->where('parent_id', $nodes->firstWhere('slug', $slug)->id))->toHaveCount($count);
    }
});
it('saves subdivisions privately and displays them in the routine without changing legacy targets', function () {
    $owner = User::factory()->create();
    $parent = DB::table('anatomy_nodes')->where('slug', 'pectoral-mayor')->first();
    $upper = DB::table('anatomy_nodes')->where('parent_id', $parent->id)->orderBy('id')->value('id');
    $other = DB::table('anatomy_nodes')->where('slug', 'deltoides')->value('id');
    $payload = ['name' => 'Press', 'type' => 'strength', 'tracking_mode' => 'weight_reps', 'default_weight_unit' => 'kg', 'primary' => $parent->muscle_group_id, 'equipment' => [1]];
    $this->actingAs($owner);
    foreach ([[$upper, $parent->id], [$other], [999999]] as $invalid) {
        $this->post('/exercises', ['anatomy' => $invalid] + $payload)->assertSessionHasErrors('anatomy');
    }
    $this->assertDatabaseCount('exercises', 0);
    $this->post('/exercises', ['anatomy' => [$upper]] + $payload)->assertSessionHasNoErrors();
    $id = DB::table('exercises')->value('id');
    $this->put("/exercises/$id", $payload)->assertSessionHasNoErrors();
    $this->get('/exercises')->assertInertia(fn (Assert $p) => $p->where('items.0.anatomy', [$upper])->has('nodes', 263));
    $row = ['exercise' => $id, 'sets' => 3, 'min' => 8, 'max' => 10, 'unit' => 'kg', 'distance_unit' => 'km'];
    $this->post('/routines', ['name' => 'Fuerza', 'base' => 0, 'split' => 'PPL', 'sessions' => [['name' => 'Push', 'rows' => [$row]]]])->assertSessionHasNoErrors();
    $this->get('/routines')->assertInertia(fn (Assert $p) => $p->where("musclesByExercise.$id.0.details.0", 'Pectoral mayor · Superior (clavicular)'));
    $this->actingAs(User::factory()->create())->get('/routines')->assertInertia(fn (Assert $p) => $p->has('musclesByExercise', 0));
    $this->put("/exercises/$id", ['anatomy' => []] + $payload)->assertNotFound();
    $this->actingAs($owner)->put("/exercises/$id", ['anatomy' => []] + $payload)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('exercise_anatomy', 0);
    $this->assertDatabaseCount('exercise_muscle_group', 1);
});
