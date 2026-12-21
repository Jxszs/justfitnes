<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->sports = [
        'display_name' => 'Alex',
        'birth_year' => 1998,
        'height_cm' => 175.25,
        'sex' => null,
        'bio' => 'Fuerza',
        'preferred_weight_unit' => 'lb',
        'preferred_body_weight_unit' => 'kg',
        'preferred_distance_unit' => 'mi',
        'show_seconds' => false,
        'timezone' => 'America/Santiago',
        'week_starts_on' => 7,
    ];
});

test('sports settings require verified account', function () {
    $this->get(route('sports.edit'))->assertRedirect(route('login'));
    $this->put(route('sports.update'), $this->sports)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create())->put(route('sports.update'), $this->sports)->assertRedirect(route('verification.notice'));
});

test('sports settings survive edits without duplicating or leaking records', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('sports.edit'))->assertInertia(fn (Assert $page) => $page->component('settings/Sports')->where('profile', null));
    $this->put(route('sports.update'), $this->sports)->assertSessionHasNoErrors()->assertRedirect(route('sports.edit'));
    $this->get(route('sports.edit'))->assertInertia(fn (Assert $page) => $page->where('profile.height_cm', 175.25)->where('preferences.show_seconds', false)->where('preferences.preferred_weight_unit', 'lb')->missing('auth.user.sports_profile'));
    foreach (['dashboard', 'calendar'] as $name) {
        $this->get(route($name))->assertInertia(fn (Assert $page) => $page->where('calendarSettings.displayName', 'Alex')->where('calendarSettings.firstDay', 7)->where('calendarSettings.timezone', 'America/Santiago')->missing('profile')->missing('auth.user.bio'));
    }
    $id = $user->sportsProfile()->value('ulid');
    expect($id)->toHaveLength(26);
    $this->put(route('sports.update'), array_merge($this->sports, ['bio' => null]))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('user_profiles', ['ulid' => $id, 'bio' => null]);
    $this->assertDatabaseCount('user_profiles', 1)->assertDatabaseCount('user_preferences', 1);
    $other = User::factory()->create();
    $this->actingAs($other)->get(route('sports.edit'))->assertInertia(fn (Assert $page) => $page->where('profile', null)->where('preferences', null));
    $this->put(route('sports.update'), $this->sports + ['user_id' => $user->id])->assertSessionHasErrors('user_id');
    $this->put(route('sports.update'), array_merge($this->sports, ['display_name' => 'Otro']))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id, 'display_name' => 'Alex']);
    $user->delete();
    $this->assertDatabaseCount('user_profiles', 1)->assertDatabaseCount('user_preferences', 1);
});

test('invalid sports data never saves either record', function () {
    $bad = [
        'timezone' => 'Mars/Base',
        'week_starts_on' => 8,
        'height_cm' => -5,
        'birth_year' => now()->year + 1,
        'preferred_weight_unit' => 'oz',
        'preferred_distance_unit' => 'm',
        'preferred_body_weight_unit' => 'g',
        'show_seconds' => 'maybe',
        'sex' => 'x',
        'bio' => str_repeat('a',
            501),
        'display_name' => str_repeat('x',
            101),
    ];
    $this->actingAs(User::factory()->create())->put(route('sports.update'), $bad)->assertSessionHasErrors(array_keys($bad));
    $this->assertDatabaseCount('user_profiles', 0)->assertDatabaseCount('user_preferences', 0);
});
