<?php

use App\Mail\SetPasswordLinkMail;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

it('reports sent, throttled, and transport-error results honestly on sendSetPasswordEmail', function (): void {
    Mail::fake();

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

    Mail::assertSent(SetPasswordLinkMail::class, 1);

    // 2. Throttled (second click in a row)
    Livewire::test('pages::settings.security')
        ->call('sendSetPasswordEmail')
        ->assertHasErrors(['setPassword'])
        ->assertDispatched('notify', message: 'Please wait a minute before asking for another link.')
        ->assertSee('Please wait a minute before asking for another link.');

    Mail::assertSent(SetPasswordLinkMail::class, 1);

    // 3. Data settings modal also uses the same honest throttled handling
    Livewire::test('pages::settings.data')
        ->call('sendSetPasswordEmail')
        ->assertHasErrors(['setPassword'])
        ->assertDispatched('notify', message: 'Please wait a minute before asking for another link.');

    // 4. Mailer exception -> caught, reported, deletes token, shows couldn't-send message (no 500, no false sent)
    Password::broker()->deleteToken($user);
    Mail::shouldReceive('to')
        ->once()
        ->andThrow(new RuntimeException('SMTP connection refused'));

    Livewire::test('pages::settings.security')
        ->call('sendSetPasswordEmail')
        ->assertHasErrors(['setPassword'])
        ->assertDispatched('notify', message: "We couldn't send the link. Please try again or contact support@emvi.dev.")
        ->assertSee("We couldn't send the link. Please try again or contact support@emvi.dev.");
});
