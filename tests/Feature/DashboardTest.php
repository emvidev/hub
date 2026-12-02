<?php

use App\Models\User;
use App\Models\Workspace;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('verified users without a workspace are redirected to onboarding', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('dashboard'))->assertRedirect(route('onboarding'));
});

test('authenticated users with a workspace can visit the dashboard', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['name' => 'Northstar Studio']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Northstar Studio');
});
