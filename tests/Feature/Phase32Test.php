<?php

use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

it('reports sent, throttled, and transport-error results honestly on sendSetPasswordEmail', function (): void {
    $user = User::factory()->create([
        'email' => 'oauth@example.test',
        'password' => null,
        'email_verified_at' => now(),
    ]);
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    // 1. Sent
    Livewire::test('pages::settings.security')
        ->call('sendSetPasswordEmail')
        ->assertHasNoErrors()
        ->assertDispatched('notify', message: "We sent a link to {$user->email} so you can set a password.");

    // 2. Throttled (second click in a row)
    Livewire::test('pages::settings.security')
        ->call('sendSetPasswordEmail')
        ->assertHasErrors(['setPassword'])
        ->assertDispatched('notify', message: 'Please wait a minute before asking for another link.')
        ->assertSee('Please wait a minute before asking for another link.');

    // 3. Mailer exception -> caught, reported, shows couldn't-send message (no 500, no false sent)
    Password::shouldReceive('sendResetLink')
        ->once()
        ->andThrow(new RuntimeException('SMTP connection refused'));

    Livewire::test('pages::settings.security')
        ->call('sendSetPasswordEmail')
        ->assertHasErrors(['setPassword'])
        ->assertDispatched('notify', message: "We couldn't send the link. Please try again or contact support@emvi.dev.")
        ->assertSee("We couldn't send the link. Please try again or contact support@emvi.dev.");

    // 4. Data settings modal also uses the same honest handling
    Password::shouldReceive('sendResetLink')
        ->once()
        ->andReturn(Password::RESET_THROTTLED);

    Livewire::test('pages::settings.data')
        ->call('sendSetPasswordEmail')
        ->assertHasErrors(['setPassword'])
        ->assertDispatched('notify', message: 'Please wait a minute before asking for another link.');
});
