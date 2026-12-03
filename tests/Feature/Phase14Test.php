<?php

use App\Actions\DeleteAccount;
use App\Actions\ExportWorkspaceData;
use App\Mail\AdminNewFeedbackMail;
use App\Mail\AdminUsageReportMail;
use App\Mail\FeedbackStatusUpdatedMail;
use App\Models\Activity;
use App\Models\Feedback;
use App\Models\FeedbackAttachment;
use App\Models\User;
use App\Models\Workspace;
use App\Providers\AppServiceProvider;
use App\Services\CurrentWorkspace;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use ZipArchive;

function createFeedbackWorkspaceOwner(array $userAttributes = []): array
{
    $user = User::factory()->create($userAttributes);
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    app(CurrentWorkspace::class)->set($workspace);

    return [$user, $workspace];
}

test('public about page renders markdown with free limits and meta tags, and authenticated pages have noindex', function (): void {
    $limits = config('plans.free');

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('Track your subscriptions and retainers, and get paid on time.')
        ->assertSee((string) $limits['clients'])
        ->assertSee((string) $limits['catalog_items'])
        ->assertSee((string) $limits['active_purchases'])
        ->assertSee('<meta name="description"', false)
        ->assertSee('<link rel="canonical"', false)
        ->assertDontSee('<meta name="robots" content="noindex', false);

    [$user] = createFeedbackWorkspaceOwner();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow" />', false);
});

test('bug report saves page url, user agent, screenshots on feedback disk, and restricts attachment access', function (): void {
    Storage::fake('local');
    Mail::fake();
    config()->set('hub.feedback_disk', 'local');
    config()->set('hub.admin_email', 'admin@hub.test');

    [$user, $workspace] = createFeedbackWorkspaceOwner();
    [$otherUser] = createFeedbackWorkspaceOwner();
    $admin = User::factory()->appOwner()->create([
        'email' => 'admin@hub.test',
        'email_verified_at' => now(),
        'two_factor_confirmed_at' => now(),
    ]);

    app(CurrentWorkspace::class)->set($workspace);

    $this->actingAs($user);

    $validPng = UploadedFile::fake()->image('bug.png', 200, 200);
    $tooLarge = UploadedFile::fake()->create('huge.png', 4096, 'image/png');
    $invalidType = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

    // Invalid file type and oversized file rejected
    Livewire::withHeaders(['User-Agent' => 'HubTestBrowser/1.0'])
        ->test('pages::feedback.submit-sheet')
        ->call('openSheet', 'bug', '/purchases/123')
        ->set('title', 'Button misaligned')
        ->set('description', 'Happens on mobile.')
        ->set('attachments', [$invalidType])
        ->call('submit')
        ->assertHasErrors(['attachments.0']);

    Livewire::test('pages::feedback.submit-sheet')
        ->call('openSheet', 'bug', '/purchases/123')
        ->set('title', 'Button misaligned')
        ->set('description', 'Happens on mobile.')
        ->set('attachments', [$tooLarge])
        ->call('submit')
        ->assertHasErrors(['attachments.0']);

    // More than 3 files rejected
    Livewire::test('pages::feedback.submit-sheet')
        ->call('openSheet', 'bug', '/purchases/123')
        ->set('title', 'Too many files')
        ->set('description', 'Four images.')
        ->set('attachments', [
            UploadedFile::fake()->image('1.png'),
            UploadedFile::fake()->image('2.png'),
            UploadedFile::fake()->image('3.png'),
            UploadedFile::fake()->image('4.png'),
        ])
        ->call('submit')
        ->assertHasErrors(['attachments']);

    // Valid bug report
    Livewire::withHeaders(['User-Agent' => 'HubTestBrowser/1.0'])
        ->test('pages::feedback.submit-sheet')
        ->call('openSheet', 'bug', '/purchases/123')
        ->set('title', 'Button misaligned')
        ->set('description', 'Happens on mobile.')
        ->set('attachments', [$validPng])
        ->call('submit')
        ->assertHasNoErrors();

    $feedback = Feedback::withoutGlobalScope('workspace')->firstOrFail();
    expect($feedback->type)->toBe(Feedback::TYPE_BUG)
        ->and($feedback->page_url)->toBe('/purchases/123')
        ->and($feedback->user_agent)->not->toBeEmpty();

    $attachment = FeedbackAttachment::firstOrFail();
    expect($attachment->disk)->toBe('local');
    Storage::disk('local')->assertExists($attachment->path);

    Mail::assertQueued(AdminNewFeedbackMail::class);

    // Submitter workspace can download
    $this->actingAs($user)
        ->get(route('feedback.attachments.show', [$feedback, $attachment]))
        ->assertOk();

    // Another workspace user gets 404
    $otherWorkspace = $otherUser->workspaces()->firstOrFail();
    app(CurrentWorkspace::class)->set($otherWorkspace);
    $this->actingAs($otherUser)
        ->get(route('feedback.attachments.show', [$feedback, $attachment]))
        ->assertNotFound();

    // Admin can download
    $this->actingAs($admin)
        ->get(route('feedback.attachments.show', [$feedback, $attachment]))
        ->assertOk();
});

test('feature request requires consent checkbox and stores consent version and timestamp', function (): void {
    Mail::fake();
    [$user] = createFeedbackWorkspaceOwner();

    $this->actingAs($user);

    Livewire::test('pages::feedback.submit-sheet')
        ->call('openSheet', 'feature', '/dashboard')
        ->set('title', 'CSV bulk export')
        ->set('description', 'Export everything in one click.')
        ->set('featureConsent', false)
        ->call('submit')
        ->assertHasErrors(['featureConsent']);

    Livewire::test('pages::feedback.submit-sheet')
        ->call('openSheet', 'feature', '/dashboard')
        ->set('title', 'CSV bulk export')
        ->set('description', 'Export everything in one click.')
        ->set('featureConsent', true)
        ->call('submit')
        ->assertHasNoErrors();

    $feedback = Feedback::withoutGlobalScope('workspace')->firstOrFail();
    expect($feedback->type)->toBe(Feedback::TYPE_FEATURE)
        ->and($feedback->feature_consent_version)->toBe(config('hub.feedback.feature_consent.version'))
        ->and($feedback->feature_consent_accepted_at)->not->toBeNull();
});

test('feedback submission is rate limited at 10 per hour per user', function (): void {
    Mail::fake();
    [$user] = createFeedbackWorkspaceOwner();
    $this->actingAs($user);

    for ($i = 1; $i <= 10; $i++) {
        Livewire::test('pages::feedback.submit-sheet')
            ->call('openSheet', 'bug', '/dashboard')
            ->set('title', "Bug {$i}")
            ->set('description', 'Details')
            ->call('submit')
            ->assertHasNoErrors();
    }

    Livewire::test('pages::feedback.submit-sheet')
        ->call('openSheet', 'bug', '/dashboard')
        ->set('title', 'Bug 11')
        ->set('description', 'Details')
        ->call('submit')
        ->assertHasErrors(['title']);

    expect(Feedback::withoutGlobalScope('workspace')->count())->toBe(10);
});

test('my feedback page shows only the workspaces own items with status and admin note', function (): void {
    [$userA, $workspaceA] = createFeedbackWorkspaceOwner();
    [$userB, $workspaceB] = createFeedbackWorkspaceOwner();

    Feedback::factory()->create([
        'workspace_id' => $workspaceA->id,
        'user_id' => $userA->id,
        'title' => 'Workspace A bug',
        'status' => Feedback::STATUS_PLANNED,
        'admin_note' => 'Scheduled for next release',
    ]);

    Feedback::factory()->create([
        'workspace_id' => $workspaceB->id,
        'user_id' => $userB->id,
        'title' => 'Workspace B secret',
    ]);

    app(CurrentWorkspace::class)->set($workspaceA);

    $this->actingAs($userA)
        ->get(route('feedback.index'))
        ->assertOk()
        ->assertSee('Workspace A bug')
        ->assertSee('Planned')
        ->assertSee('Scheduled for next release')
        ->assertDontSee('Workspace B secret');
});

test('admin feedback page requires verified admin email with 2fa and supports status, note, and duplicate count', function (): void {
    Mail::fake();
    config()->set('hub.admin_email', 'owner@hub.test');

    [$regularUser, $workspace] = createFeedbackWorkspaceOwner(['email' => 'someone@example.com']);
    $admin = User::factory()->appOwner()->create([
        'email' => 'owner@hub.test',
        'email_verified_at' => now(),
        'two_factor_confirmed_at' => null,
    ]);

    $this->actingAs($regularUser)->get(route('admin.feedback'))->assertNotFound();
    $this->actingAs($admin)->get(route('admin.feedback'))->assertNotFound();

    $admin->forceFill([
        'email_verified_at' => null,
        'two_factor_confirmed_at' => now(),
    ])->save();
    $this->actingAs($admin->fresh())->get(route('admin.feedback'))->assertNotFound();

    $admin->forceFill([
        'email_verified_at' => now(),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $adminValid = $admin->fresh();

    $primary = Feedback::factory()->feature()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $regularUser->id,
        'title' => 'Dark mode PDF',
    ]);
    $dup = Feedback::factory()->feature()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $regularUser->id,
        'title' => 'Dark PDF export',
    ]);

    expect(Gate::forUser($adminValid)->allows('admin-feedback'))->toBeTrue();
    $this->actingAs($adminValid)
        ->get(route('admin.feedback'))
        ->assertOk()
        ->assertSee('Dark mode PDF');

    // Mark dup as duplicate of primary
    Livewire::actingAs($adminValid)
        ->test('pages::admin.feedback')
        ->call('startEditing', $dup->id)
        ->set('editStatus', Feedback::STATUS_DUPLICATE)
        ->set('editDuplicateOfId', (string) $primary->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($dup->fresh()->status)->toBe(Feedback::STATUS_DUPLICATE)
        ->and($dup->fresh()->duplicate_of_id)->toBe($primary->id);

    // Request count on primary should now be 2
    Livewire::actingAs($adminValid)
        ->test('pages::admin.feedback')
        ->set('typeFilter', 'feature')
        ->assertSee('2 requests');

    // Change primary to under_review -> NO status email sent
    Livewire::actingAs($adminValid)
        ->test('pages::admin.feedback')
        ->call('startEditing', $primary->id)
        ->set('editStatus', Feedback::STATUS_UNDER_REVIEW)
        ->call('save');

    Mail::assertNothingQueued();

    // Change primary to planned with note -> status email queued
    Livewire::actingAs($adminValid)
        ->test('pages::admin.feedback')
        ->call('startEditing', $primary->id)
        ->set('editStatus', Feedback::STATUS_PLANNED)
        ->set('editAdminNote', 'Shipping next month.')
        ->call('save');

    Mail::assertQueued(FeedbackStatusUpdatedMail::class, function (FeedbackStatusUpdatedMail $mail) use ($regularUser): bool {
        return $mail->hasTo($regularUser->email)
            && $mail->newStatus === Feedback::STATUS_PLANNED
            && $mail->adminNote === 'Shipping next month.';
    });
});

test('usage report includes feedback counts and export includes feedback.csv without user agent and delete account removes files', function (): void {
    Storage::fake('local');
    Mail::fake();
    config()->set('hub.export_disk', 'local');
    config()->set('hub.feedback_disk', 'local');
    config()->set('hub.admin_email', 'admin@hub.test');

    [$user, $workspace] = createFeedbackWorkspaceOwner();

    $feedback = Feedback::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'type' => Feedback::TYPE_BUG,
        'title' => 'Export bug',
        'user_agent' => 'SecretBrowserAgent/99',
    ]);
    Feedback::factory()->feature()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'title' => 'Export feature',
    ]);

    $filePath = "feedback/{$workspace->id}/{$feedback->id}/shot.png";
    Storage::disk('local')->put($filePath, 'png-bytes');
    FeedbackAttachment::factory()->create([
        'feedback_id' => $feedback->id,
        'disk' => 'local',
        'path' => $filePath,
    ]);

    // hub:stats --email
    $this->artisan('hub:stats --email')->assertSuccessful();
    Mail::assertSent(AdminUsageReportMail::class, function (AdminUsageReportMail $mail): bool {
        return $mail->stats['feedback_bugs_7d'] === 1
            && $mail->stats['feedback_features_7d'] === 1;
    });

    // Export includes feedback.csv without user_agent
    $zipRelativePath = app(ExportWorkspaceData::class)->handle($workspace);
    $zipFullPath = Storage::disk('local')->path($zipRelativePath);
    $zip = new ZipArchive;
    expect($zip->open($zipFullPath))->toBeTrue();
    $feedbackCsv = $zip->getFromName('feedback.csv');
    $zip->close();

    expect($feedbackCsv)->not->toBeFalse()
        ->and($feedbackCsv)->toContain('Export bug')
        ->and($feedbackCsv)->not->toContain('SecretBrowserAgent/99')
        ->and($feedbackCsv)->not->toContain('user_agent');

    // DeleteAccount removes feedback rows and attachments
    app(DeleteAccount::class)->handle($user);

    expect(Feedback::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count())->toBe(0)
        ->and(FeedbackAttachment::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($filePath);
});

test('spoofed x-forwarded-for is ignored when no trusted proxies are configured and password reset uses APP_URL', function (): void {
    Notification::fake();

    // 1. Spoofed X-Forwarded-For does not change $request->ip()
    Route::get('/_test-ip', fn (Request $request): string => (string) $request->ip());

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.99'])
        ->get('/_test-ip')
        ->assertOk()
        ->assertSee('198.51.100.10')
        ->assertDontSee('203.0.113.99');

    // 2. Password reset link uses APP_URL even with spoofed X-Forwarded-Host / Host
    $user = User::factory()->create(['email' => 'victim@example.test']);
    $appUrl = 'https://hub.example.com';
    config()->set('app.url', $appUrl);
    AppServiceProvider::configureUrls(true);

    try {
        $this->withHeaders([
            'X-Forwarded-Host' => 'evil.attacker.test',
            'Host' => 'evil.attacker.test',
        ])->post('/forgot-password', [
            'email' => $user->email,
        ]);

        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use ($user): bool {
                $mail = $notification->toMail($user);
                $rendered = $mail->render();

                return str_contains($rendered, 'https://hub.example.com/reset-password/')
                    && ! str_contains($rendered, 'evil.attacker.test');
            },
        );
    } finally {
        AppServiceProvider::configureUrls(false);
    }
});

test('admin feedback prevents duplicate cycles and dashboard activity feed hides feedback events with human labels', function (): void {
    config()->set('hub.admin_email', 'owner@hub.test');

    [$user, $workspace] = createFeedbackWorkspaceOwner();
    $admin = User::factory()->appOwner()->create([
        'email' => 'owner@hub.test',
        'email_verified_at' => now(),
        'two_factor_confirmed_at' => now(),
    ]);

    $a = Feedback::factory()->feature()->create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'title' => 'Item A']);
    $b = Feedback::factory()->feature()->create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'title' => 'Item B', 'status' => Feedback::STATUS_DUPLICATE, 'duplicate_of_id' => $a->id]);

    // Refuses marking A as duplicate of B (cycle)
    Livewire::actingAs($admin)
        ->test('pages::admin.feedback')
        ->call('startEditing', $a->id)
        ->set('editStatus', Feedback::STATUS_DUPLICATE)
        ->set('editDuplicateOfId', (string) $b->id)
        ->call('save')
        ->assertHasErrors(['editDuplicateOfId']);

    expect($a->fresh()->duplicate_of_id)->toBeNull();

    // Workspace activity feed excludes feedback.* and uses human labels
    Activity::create([
        'workspace_id' => $workspace->id,
        'subject_type' => $a->getMorphClass(),
        'subject_id' => (string) $a->id,
        'actor_id' => $admin->id,
        'event' => 'feedback.status_updated',
        'created_at' => now(),
    ]);
    Activity::create([
        'workspace_id' => $workspace->id,
        'subject_type' => $workspace->getMorphClass(),
        'subject_id' => $workspace->id,
        'actor_id' => $user->id,
        'event' => 'charge.invoice_number_set',
        'created_at' => now(),
    ]);

    app(CurrentWorkspace::class)->set($workspace);
    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Invoice number updated')
        ->assertDontSee('Feedback status updated');
});
