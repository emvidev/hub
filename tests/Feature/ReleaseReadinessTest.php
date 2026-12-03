<?php

use App\Actions\CreatePurchase;
use App\Actions\DeleteAccount;
use App\Actions\ExportWorkspaceData;
use App\Jobs\DeleteAccountJob;
use App\Jobs\ExportWorkspaceDataJob;
use App\Mail\WorkspaceExportReadyMail;
use App\Models\Activity;
use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('exports only own-workspace data into a ZIP and serves it via a signed 24h URL', function () {
    Storage::fake('local');
    Mail::fake();

    $userA = User::factory()->create(['email' => 'a@studio.test']);
    $wsA = Workspace::factory()->create(['name' => 'Alpha Studio', 'currency' => 'USD']);
    $wsA->users()->attach($userA->id, ['role' => 'owner']);

    $userB = User::factory()->create(['email' => 'b@studio.test']);
    $wsB = Workspace::factory()->create(['name' => 'Beta Studio', 'currency' => 'USD']);
    $wsB->users()->attach($userB->id, ['role' => 'owner']);

    $clientA = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $wsA->id, 'name' => 'Alpha Client']);
    $clientB = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $wsB->id, 'name' => 'Beta Client Secret']);

    $catalogA = CatalogItem::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'name' => 'Alpha Service',
        'default_type' => 'one_time',
        'default_price_minor' => 10000,
    ]);
    $catalogB = CatalogItem::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'name' => 'Beta Service Secret',
        'default_type' => 'one_time',
        'default_price_minor' => 20000,
    ]);

    app(CreatePurchase::class)->handle($wsA, $userA, [
        'client_id' => $clientA->id,
        'catalog_item_id' => $catalogA->id,
        'title' => 'Alpha Purchase',
        'amount_minor' => 10000,
        'type' => 'one_time',
        'due_date' => now()->addDays(5)->toDateString(),
    ]);
    app(CreatePurchase::class)->handle($wsB, $userB, [
        'client_id' => $clientB->id,
        'catalog_item_id' => $catalogB->id,
        'title' => 'Beta Purchase Secret',
        'amount_minor' => 20000,
        'type' => 'one_time',
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    app()->call([new ExportWorkspaceDataJob($wsA->id, $userA->id), 'handle']);

    $downloadUrl = null;
    Mail::assertSent(WorkspaceExportReadyMail::class, function (WorkspaceExportReadyMail $mail) use (&$downloadUrl): bool {
        $downloadUrl = $mail->downloadUrl;

        return true;
    });

    expect($downloadUrl)->not->toBeNull();

    // User B cannot download User A's signed export
    $this->actingAs($userB)->get($downloadUrl)->assertForbidden();

    // User A can download the signed export
    $this->actingAs($userA)->get($downloadUrl)->assertOk();

    // Inspect ZIP contents directly
    $zipPath = app(ExportWorkspaceData::class)->handle($wsA);
    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('local')->path($zipPath)))->toBeTrue();

    $clientsCsv = $zip->getFromName('clients.csv');
    $catalogCsv = $zip->getFromName('catalog_items.csv');
    $purchasesCsv = $zip->getFromName('purchases.csv');
    $chargesCsv = $zip->getFromName('charges.csv');
    $zip->close();

    expect(str_starts_with($clientsCsv, "\xEF\xBB\xBF"))->toBeTrue();
    expect($clientsCsv)->toContain('Alpha Client')->not->toContain('Beta Client Secret');
    expect($catalogCsv)->toContain('Alpha Service')->not->toContain('Beta Service Secret');
    expect($purchasesCsv)->toContain('Alpha Purchase')->not->toContain('Beta Purchase Secret');
    expect($chargesCsv)->toContain('10000')->not->toContain('20000');
});

it('requires password and deletes all workspace and user rows across every table on account deletion', function () {
    Queue::fake();

    $user = User::factory()->create(['password' => bcrypt('secret-pass')]);
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $otherUser = User::factory()->create();
    $otherWs = Workspace::factory()->create();
    $otherWs->users()->attach($otherUser->id, ['role' => 'owner']);

    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'To Delete']);
    $otherClient = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $otherWs->id, 'name' => 'Keep Me']);

    $catalog = CatalogItem::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Cat',
        'default_type' => 'one_time',
        'default_price_minor' => 5000,
    ]);
    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'catalog_item_id' => $catalog->id,
        'title' => 'Deal',
        'amount_minor' => 5000,
        'type' => 'one_time',
        'due_date' => now()->addDays(5)->toDateString(),
    ]);
    EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'digest',
        'user_id' => $user->id,
        'recipient_email' => $user->email,
        'dedupe_key' => "digest:{$workspace->id}:2025-05-01",
        'status' => 'sent',
    ]);

    // Wrong password fails
    Livewire::actingAs($user)
        ->test('pages::settings.data')
        ->set('password', 'wrong-password')
        ->call('deleteAccount')
        ->assertHasErrors(['password']);

    Queue::assertNothingPushed();

    $workspace->update(['client_reminders_enabled' => true, 'digest_enabled' => true]);

    // Correct password disables emails synchronously, queues DeleteAccountJob, and redirects home
    Livewire::actingAs($user)
        ->test('pages::settings.data')
        ->set('password', 'secret-pass')
        ->call('deleteAccount')
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect($workspace->fresh()->client_reminders_enabled)->toBeFalse();
    expect($workspace->fresh()->digest_enabled)->toBeFalse();
    Queue::assertPushed(DeleteAccountJob::class);

    // Run deletion action and verify every table is clean for $workspace while $otherWs remains intact
    app(DeleteAccount::class)->handle($user->fresh());

    expect(User::find($user->id))->toBeNull();
    expect(Workspace::find($workspace->id))->toBeNull();
    expect(DB::table('workspace_user')->where('workspace_id', $workspace->id)->count())->toBe(0);
    expect(Client::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count())->toBe(0);
    expect(CatalogItem::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count())->toBe(0);
    expect(Purchase::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count())->toBe(0);
    expect(Charge::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count())->toBe(0);
    expect(Activity::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count())->toBe(0);
    expect(EmailLog::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count())->toBe(0);

    expect(Client::withoutGlobalScope('workspace')->find($otherClient->id))->not->toBeNull();
});

it('enforces hourly rate limits on test emails (5/hr), exports (3/hr), and CSV imports (10/hr)', function () {
    Queue::fake();
    Mail::fake();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    // Test email: 5/hr (still blocked after 50 minutes, allowed after 61 minutes)
    $reminders = Livewire::actingAs($user)->test('pages::settings.reminders');
    foreach (range(1, 5) as $i) {
        $reminders->call('sendTestEmail')->assertHasNoErrors();
    }
    $reminders->call('sendTestEmail')->assertHasErrors(['testEmail']);

    $this->travel(50)->minutes();
    $reminders->call('sendTestEmail')->assertHasErrors(['testEmail']);

    $this->travel(12)->minutes();
    $reminders->call('sendTestEmail')->assertHasNoErrors();

    // Export: 3/hr
    $dataPage = Livewire::actingAs($user)->test('pages::settings.data');
    foreach (range(1, 3) as $i) {
        $dataPage->call('requestExport')->assertHasNoErrors();
    }
    $dataPage->call('requestExport')->assertHasErrors(['export']);

    // CSV import: 10/hr
    $clientsPage = Livewire::actingAs($user)->test('pages::clients.index');
    foreach (range(1, 10) as $i) {
        $file = UploadedFile::fake()->createWithContent("clients-{$i}.csv", "name,email\nClient {$i},c{$i}@example.test\n");
        $clientsPage->set('csvFile', $file)->call('importCsv')->assertHasNoErrors();
    }
    $extraFile = UploadedFile::fake()->createWithContent('clients-11.csv', "name,email\nClient 11,c11@example.test\n");
    $clientsPage->set('csvFile', $extraFile)->call('importCsv')->assertHasErrors(['csvFile']);
});

it('serves terms, privacy, register links, and root redirects cleanly', function () {
    $this->get('/')->assertRedirect(route('login'));
    $this->get(route('terms'))->assertOk()->assertSee('Terms of Service');
    $this->get(route('privacy'))->assertOk()->assertSee('Privacy Policy');
    $this->get(route('register'))->assertOk()->assertSee(route('terms'))->assertSee(route('privacy'));

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
});

it('prunes export files older than 24 hours via hub:prune-exports', function () {
    Storage::fake('local');
    $disk = Storage::disk('local');

    $disk->put('exports/ws1/old.zip', 'old');
    $disk->put('exports/ws1/recent.zip', 'recent');

    touch($disk->path('exports/ws1/old.zip'), now()->subHours(25)->getTimestamp());
    touch($disk->path('exports/ws1/recent.zip'), now()->subHours(2)->getTimestamp());

    Artisan::call('hub:prune-exports');

    expect($disk->exists('exports/ws1/old.zip'))->toBeFalse();
    expect($disk->exists('exports/ws1/recent.zip'))->toBeTrue();
});
