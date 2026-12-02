<?php

use App\Actions\CreateWorkspace;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Livewire\Livewire;

test('verified user without a workspace cannot reach app pages except onboarding', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('onboarding'));

    $this->actingAs($user)
        ->get(route('workspace.settings'))
        ->assertRedirect(route('onboarding'));

    $this->actingAs($user)
        ->get(route('onboarding'))
        ->assertOk();
});

test('submitting onboarding creates exactly one workspace and one owner membership', function () {
    $user = User::factory()->create(['email' => 'owner@example.com']);

    Livewire::actingAs($user)
        ->test('pages::onboarding')
        ->set('name', 'Northstar Studio')
        ->set('currency', 'EUR')
        ->set('timezone', 'Europe/Berlin')
        ->set('contactEmail', 'billing@northstar.test')
        ->call('createWorkspace')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    expect($user->workspaces()->count())->toBe(1);

    $workspace = $user->workspaces()->firstOrFail();
    expect($workspace->name)->toBe('Northstar Studio')
        ->and($workspace->currency)->toBe('EUR')
        ->and($workspace->timezone)->toBe('Europe/Berlin')
        ->and($workspace->contact_email)->toBe('billing@northstar.test')
        ->and($workspace->plan)->toBe('free')
        ->and($workspace->pivot->role)->toBe('owner');
});

test('workspace settings locks currency once a purchase exists', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD', 'timezone' => 'UTC']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $client = Client::factory()->create(['workspace_id' => $workspace->id]);
    Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'currency' => 'USD',
    ]);

    Livewire::actingAs($user)
        ->test('pages::settings.workspace')
        ->set('name', 'Updated Studio')
        ->set('currency', 'EUR')
        ->call('updateWorkspaceSettings')
        ->assertHasNoErrors();

    expect($workspace->fresh()->name)->toBe('Updated Studio')
        ->and($workspace->fresh()->currency)->toBe('USD');
});

test('CreateWorkspace action is idempotent when called twice for the same user', function () {
    $user = User::factory()->create();
    $action = app(CreateWorkspace::class);

    $first = $action->handle($user, ['name' => 'First Studio', 'currency' => 'USD', 'timezone' => 'UTC']);
    $second = $action->handle($user, ['name' => 'Second Studio', 'currency' => 'EUR', 'timezone' => 'UTC']);

    expect($second->id)->toBe($first->id)
        ->and($user->workspaces()->count())->toBe(1)
        ->and(Workspace::query()->count())->toBe(1);
});
