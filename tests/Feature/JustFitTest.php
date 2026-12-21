<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('justfit welcome is public', function () {
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Welcome'));
});

test('justfit modules require a verified account', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create())->get(route($route))->assertRedirect(route('verification.notice'));
    $this->actingAs(User::factory()->create())->get(route($route))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component(ucfirst($route)));
})->with(['dashboard', 'routines', 'exercises', 'calendar', 'history', 'progress']);
