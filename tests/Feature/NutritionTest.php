<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function nutritionLabel(array $changes = []): array
{
    return $changes + ['name' => 'Avena de prueba', 'basis' => '100g', 'calories' => '380,25', 'protein' => 13, 'carbs' => 60, 'fat' => 7];
}

function nutritionEntry(int $food, array $changes = []): array
{
    return $changes + ['food' => $food, 'quantity' => '37,5', 'meal' => 'breakfast', 'day' => '2027-02-01', 'zone' => 'UTC'];
}

function nutritionTargets(array $changes = []): array
{
    return $changes + ['calories' => 2000, 'protein' => 100, 'carbs' => null, 'fat' => null, 'water' => 2000];
}

beforeEach(function () {
    $this->travelTo('2027-02-01 12:00:00');
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);
});

it('scales each label basis and keeps the historical label when an entry is edited', function () {
    $this->post('/nutrition/foods', nutritionLabel())->assertSessionHasNoErrors();
    $food = DB::table('nutrition_foods')->sole()->id;
    $this->post('/nutrition/entries', nutritionEntry($food))->assertSessionHasNoErrors();
    $entry = DB::table('nutrition_entries')->sole()->id;
    $this->put('/nutrition/foods/'.$food, nutritionLabel(['name' => 'Nueva etiqueta', 'basis' => 'serving', 'calories' => 70]))->assertSessionHasNoErrors();
    $this->patch('/nutrition/foods/'.$food.'/archive', ['archived' => true])->assertSessionHasNoErrors();
    $this->post('/nutrition/entries', nutritionEntry($food))->assertNotFound();

    $this->get('/nutrition')->assertInertia(fn (Assert $p) => $p->component('Nutrition')
        ->where('entries.0.name', 'Avena de prueba')->where('entries.0.basis', '100g')
        ->where('entries.0.quantity', 37.5)->where('totals.calories', 142.594)->where('totals.protein', 4.875)
        ->where('foods.0.archived', true));
    $this->put('/nutrition/entries/'.$entry, nutritionEntry($food, ['quantity' => 80, 'meal' => 'snack']))->assertSessionHasNoErrors();
    $this->patch('/nutrition/foods/'.$food.'/archive', ['archived' => false])->assertSessionHasNoErrors();
    $this->post('/nutrition/entries', nutritionEntry($food, ['quantity' => 1.5, 'meal' => 'lunch']))->assertSessionHasNoErrors();
    $this->post('/nutrition/foods', nutritionLabel(['name' => 'Bebida', 'basis' => '100ml', 'calories' => 20, 'protein' => 0, 'carbs' => 5, 'fat' => 0]))->assertSessionHasNoErrors();
    $drink = DB::table('nutrition_foods')->where('name', 'Bebida')->value('id');
    $this->post('/nutrition/entries', nutritionEntry($drink, ['quantity' => 250, 'meal' => 'dinner']))->assertSessionHasNoErrors();

    $this->get('/nutrition')->assertInertia(fn (Assert $p) => $p->has('entries', 3)
        ->where('entries.0.basis', '100g')->where('entries.0.meal', 'snack')->where('entries.0.nutrients.calories', 304.2)
        ->where('entries.1.basis', 'serving')->where('entries.1.nutrients.calories', 105)
        ->where('entries.2.basis', '100ml')->where('entries.2.nutrients.calories', 50)->where('entries.2.nutrients.carbs', 12.5)
        ->where('totals.calories', 459.2)->where('totals.water', 0));
    $this->delete('/nutrition/entries/'.$entry)->assertRedirect();
    $this->get('/nutrition')->assertInertia(fn (Assert $p) => $p->has('entries', 2)->where('totals.calories', 155));
});

it('records and corrects water separately and preserves older goals according to the account date', function () {
    $this->owner->preferences()->create(['timezone' => 'America/Santiago']);
    $this->travelTo('2027-02-02 01:30:00');
    $this->put('/nutrition/goals', nutritionTargets(['zone' => 'UTC']))->assertSessionHasNoErrors();
    $this->post('/nutrition/water', ['day' => '2027-02-01', 'milliliters' => 450])->assertSessionHasNoErrors();
    $id = DB::table('nutrition_water')->sole()->id;
    $this->put('/nutrition/water/'.$id, ['day' => '2027-02-01', 'milliliters' => 600])->assertSessionHasNoErrors();
    $this->post('/nutrition/water', ['day' => '2027-02-02', 'milliliters' => 400])->assertSessionHasErrors('day');
    $this->get('/nutrition')->assertInertia(fn (Assert $p) => $p
        ->where('day', '2027-02-01')->where('totals.water', 600)->where('totals.calories', 0)
        ->where('targets.water', 2000)->where('targets.carbs', null)->where('days.0', '2027-02-01'));

    $this->travelTo('2027-02-02 04:00:00');
    $this->put('/nutrition/goals', nutritionTargets(['calories' => null, 'water' => 1800]))->assertSessionHasNoErrors();
    $this->get('/nutrition')->assertInertia(fn (Assert $p) => $p->where('targets.water', 1800)->where('targets.calories', null)->where('totals.water', 0));
    $this->get('/nutrition?date=2027-02-01')->assertInertia(fn (Assert $p) => $p->where('targets.calories', 2000)
        ->where('targets.water', 2000)->where('currentTargets.water', 1800));
    $this->put('/nutrition/water/'.$id, ['day' => '2027-02-02', 'milliliters' => 600])->assertSessionHasNoErrors();
    $this->get('/nutrition')->assertInertia(fn (Assert $p) => $p->where('totals.water', 600));
    $this->get('/nutrition?date=2027-02-01')->assertInertia(fn (Assert $p) => $p->where('totals.water', 0));
    $this->delete('/nutrition/water/'.$id)->assertRedirect();
    $this->get('/nutrition?date=2027-02-01')->assertInertia(fn (Assert $p) => $p->where('totals.water', 0)->has('days', 0));
});

it('rejects invalid amounts, meals and dates', function () {
    $this->post('/nutrition/foods', nutritionLabel(['basis' => '1kg', 'calories' => '1.000,1', 'protein' => -1]))->assertSessionHasErrors(['basis', 'calories', 'protein']);
    $this->post('/nutrition/foods', nutritionLabel())->assertSessionHasNoErrors();
    $food = DB::table('nutrition_foods')->sole()->id;
    $this->post('/nutrition/entries', nutritionEntry($food, ['quantity' => 0, 'meal' => 'unknown', 'day' => '2027-02-02']))
        ->assertSessionHasErrors(['quantity', 'meal', 'day']);
    $this->post('/nutrition/water', ['day' => '2027-02-01', 'milliliters' => 1.5])->assertSessionHasErrors('milliliters');
    $this->put('/nutrition/goals', nutritionTargets(['calories' => -1, 'water' => 0]))->assertSessionHasErrors(['calories', 'water']);
    $this->assertDatabaseCount('nutrition_entries', 0);
    $this->assertDatabaseCount('nutrition_water', 0);
    $this->assertDatabaseCount('nutrition_goals', 0);
});

it('isolates the catalog, food diary, hydration and goals between accounts', function () {
    $this->post('/nutrition/foods', nutritionLabel())->assertSessionHasNoErrors();
    $food = DB::table('nutrition_foods')->sole()->id;
    $this->post('/nutrition/entries', nutritionEntry($food))->assertSessionHasNoErrors();
    $entry = DB::table('nutrition_entries')->sole()->id;
    $this->post('/nutrition/water', ['day' => '2027-02-01', 'milliliters' => 500])->assertSessionHasNoErrors();
    $drink = DB::table('nutrition_water')->sole()->id;
    $this->put('/nutrition/goals', nutritionTargets())->assertSessionHasNoErrors();

    $other = User::factory()->create();
    $this->actingAs($other)->get('/nutrition')->assertInertia(fn (Assert $p) => $p
        ->has('entries', 0)->has('foods', 0)->has('water', 0)->has('days', 0)->where('targets.calories', null));
    $this->put('/nutrition/foods/'.$food, nutritionLabel())->assertNotFound();
    $this->patch('/nutrition/foods/'.$food.'/archive', ['archived' => true])->assertNotFound();
    $this->post('/nutrition/entries', nutritionEntry($food))->assertNotFound();
    $this->put('/nutrition/entries/'.$entry, nutritionEntry($food))->assertNotFound();
    $this->delete('/nutrition/entries/'.$entry)->assertNotFound();
    $this->put('/nutrition/water/'.$drink, ['day' => '2027-02-01', 'milliliters' => 100])->assertNotFound();
    $this->delete('/nutrition/water/'.$drink)->assertNotFound();
    $this->assertDatabaseHas('nutrition_water', ['id' => $drink, 'milliliters' => 500, 'user_id' => $this->owner->id]);
    $this->assertDatabaseCount('nutrition_entries', 1);
});

it('shows the authenticated user daily targets and totals with its configured timezone', function () {
    $this->owner->preferences()->create(['timezone' => 'America/Santiago']);
    $this->travelTo('2027-02-02 01:30:00');
    $this->post('/nutrition/foods', nutritionLabel(['calories' => 440]))->assertSessionHasNoErrors();
    $food = DB::table('nutrition_foods')->sole()->id;
    $this->post('/nutrition/entries', nutritionEntry($food, ['quantity' => 200]))->assertSessionHasNoErrors();
    $this->post('/nutrition/entries', nutritionEntry($food, ['day' => '2027-01-31', 'quantity' => 100]))->assertSessionHasNoErrors();
    $this->post('/nutrition/water', ['day' => '2027-02-01', 'milliliters' => 750])->assertSessionHasNoErrors();
    $this->post('/nutrition/water', ['day' => '2027-01-31', 'milliliters' => 100])->assertSessionHasNoErrors();
    $this->put('/nutrition/goals', nutritionTargets(['calories' => 3500, 'water' => 2400]))->assertSessionHasNoErrors();

    $this->get('/dashboard?zone=UTC')->assertInertia(fn (Assert $p) => $p
        ->where('nutritionToday.day', '2027-02-01')->where('nutritionToday.calories.value', 880)
        ->where('nutritionToday.calories.goal', 3500)->where('nutritionToday.water.value', 750)->where('nutritionToday.water.goal', 2400));
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertInertia(fn (Assert $p) => $p
        ->where('nutritionToday.calories.value', 0)->where('nutritionToday.calories.goal', null)
        ->where('nutritionToday.water.value', 0)->where('nutritionToday.water.goal', null));
});
