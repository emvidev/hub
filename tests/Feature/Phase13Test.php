<?php

use App\Actions\ExportWorkspaceData;
use App\Mail\AdminUsageReportMail;
use App\Models\Activity;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

it('sends Hub-branded verify and reset password emails with plain-text parts and no Laravel branding', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create(['name' => 'Samira']);

    $verifyNotification = new VerifyEmail;
    $verifyMail = $verifyNotification->toMail($user);
    expect($verifyMail->subject)->toBe('Confirm your email for Hub');
    expect($verifyMail->view)->toBe(['mail.verify-email', 'mail.verify-email-text']);

    $verifyHtml = html_entity_decode(view('mail.verify-email', $verifyMail->viewData)->render(), ENT_QUOTES);
    $verifyText = view('mail.verify-email-text', $verifyMail->viewData)->render();
    expect($verifyHtml)
        ->toContain('Hi Samira, confirm your email address to finish setting up Hub.')
        ->toContain('Confirm email')
        ->toContain('expires in '.config('auth.verification.expire', 60).' minutes')
        ->not->toContain('Laravel');
    expect($verifyText)
        ->toContain('Hi Samira, confirm your email address to finish setting up Hub.')
        ->not->toContain('Laravel');

    $resetNotification = new ResetPassword('test-token-123');
    $resetMail = $resetNotification->toMail($user);
    expect($resetMail->subject)->toBe('Reset your Hub password');
    expect($resetMail->view)->toBe(['mail.reset-password', 'mail.reset-password-text']);

    $resetHtml = html_entity_decode(view('mail.reset-password', $resetMail->viewData)->render(), ENT_QUOTES);
    $resetText = view('mail.reset-password-text', $resetMail->viewData)->render();
    expect($resetHtml)
        ->toContain('We got a request to reset the password for your Hub account.')
        ->toContain('Reset password')
        ->toContain('test-token-123')
        ->not->toContain('Laravel');
    expect($resetText)
        ->toContain('We got a request to reset the password for your Hub account.')
        ->not->toContain('Laravel');
});

it('renders custom error pages and renders 500 and 503 without database access', function () {
    $this->get('/this-route-does-not-exist-404')
        ->assertNotFound()
        ->assertSee("We couldn't find that page.")
        ->assertSee('Log in');

    $html500 = view('errors.500')->render();
    expect($html500)->toContain('Something went wrong on our side.');

    $html503 = view('errors.503')->render();
    expect($html503)->toContain('Hub is being updated.');
});

it('validates signed export URLs behind an HTTPS proxy', function () {
    Storage::fake('local');

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $filename = 'export-proxy-test.zip';
    Storage::disk('local')->put("exports/{$workspace->id}/{$filename}", 'zip-bytes');

    URL::forceScheme('https');
    $signedUrl = URL::temporarySignedRoute('exports.download', now()->addHour(), [
        'workspace' => $workspace->id,
        'file' => $filename,
    ]);
    URL::forceScheme(null);

    $host = (string) parse_url($signedUrl, PHP_URL_HOST);
    $pathAndQuery = parse_url($signedUrl, PHP_URL_PATH).'?'.parse_url($signedUrl, PHP_URL_QUERY);

    TrustProxies::at(['127.0.0.1']);

    try {
        $this->actingAs($user)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders([
                'X-Forwarded-Proto' => 'https',
            ])
            ->get("http://{$host}{$pathAndQuery}")
            ->assertOk();
    } finally {
        TrustProxies::at([]);
    }
});

it('refuses to run DatabaseSeeder in production', function () {
    $originalEnv = app()->environment();
    app()->detectEnvironment(fn (): string => 'production');

    try {
        (new DatabaseSeeder)->run();
    } finally {
        app()->detectEnvironment(fn (): string => $originalEnv);
    }

    expect(User::count())->toBe(0);
    expect(Workspace::count())->toBe(0);
});

it('shows feedback and upgrade contact links only when SUPPORT_EMAIL is set and renders the Plan card', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['name' => 'Studio Nova', 'plan' => 'free']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Client One',
    ]);

    // Upgrade contact hidden when support_email is empty; in-app Send feedback always shown
    config()->set('hub.support_email', null);
    $this->actingAs($user)
        ->get(route('workspace.settings'))
        ->assertOk()
        ->assertSee('Free plan')
        ->assertSee('1 of 25 clients')
        ->assertSee('Send feedback')
        ->assertDontSee('mailto:', false)
        ->assertDontSee('Need more? Contact us to upgrade.');

    // Upgrade contact visible when support_email is set
    config()->set('hub.support_email', 'support@hub.example');
    $this->actingAs($user)
        ->get(route('workspace.settings'))
        ->assertOk()
        ->assertSee('Send feedback')
        ->assertSee('mailto:support@hub.example', false)
        ->assertSee('Need more? Contact us to upgrade.');
});

it('computes accurate PII-free usage counts across workspaces in hub:stats and emails HUB_ADMIN_EMAIL', function () {
    Mail::fake();
    config()->set('hub.admin_email', 'founder@hub.example');

    $ownerA = User::factory()->create(['name' => 'Secret Owner A', 'email' => 'secret-a@example.test']);
    $wsA = Workspace::factory()->create(['name' => 'Secret Studio A']);
    $wsA->users()->attach($ownerA->id, ['role' => 'owner']);
    $clientA = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'name' => 'Secret Client A',
        'email' => 'client-a@example.test',
    ]);
    $purchaseA = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'client_id' => $clientA->id,
        'title' => 'Deal A',
        'type' => 'one_time',
        'amount_minor' => 10000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'purchase_id' => $purchaseA->id,
        'sequence' => 0,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => now()->toDateString(),
        'paid_at' => now(),
    ]);
    Activity::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'actor_id' => $ownerA->id,
        'subject_type' => Purchase::class,
        'subject_id' => $purchaseA->id,
        'event' => 'purchase.created',
    ]);

    $ownerB = User::factory()->unverified()->create(['name' => 'Secret Owner B', 'email' => 'secret-b@example.test']);
    $wsB = Workspace::factory()->create(['name' => 'Secret Studio B']);
    $wsB->users()->attach($ownerB->id, ['role' => 'owner']);
    $clientB = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'name' => 'Secret Client B',
        'email' => 'client-b@example.test',
    ]);
    $purchaseB = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'client_id' => $clientB->id,
        'title' => 'Deal B',
        'type' => 'recurring',
        'frequency' => 'monthly',
        'amount_minor' => 20000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'type' => 'client_due_soon',
        'recipient_email' => 'client-b@example.test',
        'dedupe_key' => 'stat-test-1',
        'status' => 'sent',
        'sent_at' => now(),
    ]);

    Artisan::call('hub:stats', ['--email' => true]);
    $output = Artisan::output();

    expect($output)
        ->toContain('2 / 1') // users total / verified
        ->toContain('2 / 2 / 1') // workspaces total / with purchase / active 7d
        ->not->toContain('Secret')
        ->not->toContain('secret-a@example.test')
        ->not->toContain('client-a@example.test');

    Mail::assertSent(AdminUsageReportMail::class, function (AdminUsageReportMail $mail): bool {
        $html = $mail->render();

        return $mail->hasTo('founder@hub.example')
            && $mail->stats['clients_total'] === 2
            && $mail->stats['payments_received_7d'] === 1
            && $mail->stats['client_reminders_7d'] === 1
            && ! str_contains($html, 'Secret');
    });
});

it('renders Terms and Privacy legal pages from Markdown with Last updated date', function () {
    $this->get(route('terms'))
        ->assertOk()
        ->assertSee('Terms of Service')
        ->assertSee('Last updated: December 3, 2026')
        ->assertSee('Placeholder, replace before launch.');

    $this->get(route('privacy'))
        ->assertOk()
        ->assertSee('Privacy Policy')
        ->assertSee('Last updated: December 3, 2026')
        ->assertSee('Placeholder, replace before launch.');
});

it('streams exports from configured s3 disk via signed route and resolves logo URLs from logo disk', function () {
    Storage::fake('s3');
    config()->set('hub.export_disk', 's3');
    config()->set('hub.logo_disk', 's3');

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'logo_path' => 'logos/test/logo.png',
    ]);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Storage::disk('s3')->put('logos/test/logo.png', 'png-bytes');
    expect($workspace->logoUrl())->toBe(Storage::disk('s3')->url('logos/test/logo.png'));

    $relativePath = app(ExportWorkspaceData::class)->handle($workspace);
    expect(Storage::disk('s3')->exists($relativePath))->toBeTrue();

    $signedUrl = URL::temporarySignedRoute('exports.download', now()->addHour(), [
        'workspace' => $workspace->id,
        'file' => basename($relativePath),
    ]);

    $this->actingAs($user)
        ->get($signedUrl)
        ->assertOk();
});
