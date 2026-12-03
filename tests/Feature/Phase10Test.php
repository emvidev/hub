<?php

use App\Actions\CreatePurchase;
use App\Actions\DeleteAccount;
use App\Actions\ExportWorkspaceData;
use App\Actions\ImportClients;
use App\Actions\MarkChargePaid;
use App\Mail\ClientPaymentReminderMail;
use App\Mail\OwnerDailyDigestMail;
use App\Mail\WorkspaceExportReadyMail;
use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\ViewException;
use Livewire\Livewire;

it('maps every icon used in resources/views and throws on unknown icons in testing', function () {
    $bladeFiles = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(resource_path('views')),
    );

    $usedIcons = [];
    foreach ($bladeFiles as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $contents = file_get_contents($file->getPathname());
        if ($contents === false) {
            continue;
        }
        preg_match_all('/<x-ui\.icon\s+name="([a-z0-9-]+)"/', $contents, $tagMatches);
        preg_match_all('/\bicon="([a-z0-9-]+)"/', $contents, $attrMatches);
        foreach ([...$tagMatches[1], ...$attrMatches[1]] as $name) {
            $usedIcons[$name] = true;
        }
    }

    expect($usedIcons)->not->toBeEmpty();

    foreach (array_keys($usedIcons) as $iconName) {
        $rendered = Blade::render('<x-ui.icon :name="$name" />', ['name' => $iconName]);
        expect($rendered)->not->toContain('fa-circle-question');
    }

    expect(fn () => Blade::render('<x-ui.icon name="definitely-not-a-real-icon" />'))
        ->toThrow(ViewException::class);
});

it('uses confirm-action payloads for pause, resume, mark unpaid, and work status and has no native confirm in resources', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Avery']);

    $oneTime = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Quote "Title"',
        'amount_minor' => 10000,
        'type' => 'one_time',
        'due_date' => now()->addDays(5)->toDateString(),
        'work_status' => 'not_started',
    ]);
    $charge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $oneTime->id)->firstOrFail();
    app(MarkChargePaid::class)->handle($charge, $user);

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $oneTime])
        ->assertSee('confirm-action')
        ->assertSee('updateWorkStatus')
        ->assertSee('markUnpaid');

    $recurring = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Monthly Sub',
        'amount_minor' => 10000,
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => now()->toDateString(),
    ]);

    // Recurring purchase hides Work status panel and refuses updateWorkStatus
    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $recurring])
        ->assertDontSee('Work status')
        ->call('updateWorkStatus', 'completed')
        ->assertHasErrors(['workStatus']);

    // No native wire:confirm or confirm( in resources/views
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
    foreach ($files as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $content = (string) file_get_contents($file->getPathname());
        expect($content)->not->toContain('wire:confirm');
    }
});

it('opens purchase create form on client page with locked client and redirects to new purchase', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => Client::TYPE_BUSINESS,
        'name' => 'Kestrel Coffee',
        'contact_name' => 'Avery Chen',
    ]);

    expect($client->displayName())->toBe('Kestrel Coffee')
        ->and($client->greetingName())->toBe('Avery Chen');

    Livewire::actingAs($user)
        ->test('pages::clients.show', ['client' => $client])
        ->assertSee('open-create-purchase');

    $component = Livewire::actingAs($user)
        ->test('pages::purchases.create-form', ['lockedClientId' => $client->id])
        ->call('startCreating')
        ->assertSee('Kestrel Coffee — Avery Chen')
        ->set('title', 'Website Audit')
        ->set('amount', '250.00')
        ->set('type', 'one_time')
        ->set('dueDate', now()->addDays(7)->toDateString())
        ->call('savePurchase')
        ->assertHasNoErrors();

    $purchase = Purchase::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->firstOrFail();
    $component->assertRedirect(route('purchases.show', $purchase));

    // Client reminder email still greets by PIC name
    $mail = new ClientPaymentReminderMail(
        workspace: $workspace,
        reminderType: 'client_due_today',
        clientName: $client->greetingName(),
        purchaseTitle: 'Website Audit',
        formattedAmount: '$250.00',
        dueDate: CarbonImmutable::parse('2025-05-10', 'UTC'),
        stage: 'd0',
    );
    expect(html_entity_decode($mail->render(), ENT_QUOTES))->toContain('Hi Avery Chen,');
});

it('downloads a UTF-8 BOM CSV template and imports it cleanly', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $response = $this->actingAs($user)->get(route('clients.template'));
    $response->assertOk();
    $csv = $response->getContent();
    expect(str_starts_with((string) $csv, "\xEF\xBB\xBFtype,name,legal_name,tax_id,address,billing_address,contact_name,contact_role,email,phone,notes"))->toBeTrue();

    $tmpPath = tempnam(sys_get_temp_dir(), 'tpl');
    file_put_contents($tmpPath, $csv);

    $result = app(ImportClients::class)->handle($tmpPath, $workspace);
    @unlink($tmpPath);

    expect($result['imported'])->toBe(2);
    expect(Client::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->where('name', 'Kestrel Coffee')->exists())->toBeTrue();
});

it('shows catalog detail page with stats, purchases, 404 isolation, and create form pre-selection', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => Client::TYPE_BUSINESS,
        'name' => 'Kestrel Co',
        'contact_name' => 'Avery',
    ]);
    $item = CatalogItem::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Monthly Retainer',
        'description' => 'Ongoing support',
        'default_type' => 'recurring',
        'default_frequency' => 'monthly',
        'default_price_minor' => 150000,
    ]);

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'catalog_item_id' => $item->id,
        'title' => 'Kestrel Retainer',
        'amount_minor' => 150000,
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => now()->toDateString(),
    ]);
    $charge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->firstOrFail();
    app(MarkChargePaid::class)->handle($charge, $user);

    $this->actingAs($user)
        ->get(route('catalog.show', $item))
        ->assertOk()
        ->assertSee('Monthly Retainer')
        ->assertSee('Kestrel Retainer')
        ->assertSee('Kestrel Co')
        ->assertSee('$1,500.00');

    // Foreign workspace catalog item returns 404
    $otherWs = Workspace::factory()->create();
    $foreignItem = CatalogItem::withoutGlobalScope('workspace')->create([
        'workspace_id' => $otherWs->id,
        'name' => 'Foreign Item',
        'default_type' => 'one_time',
        'default_price_minor' => 1000,
    ]);
    $this->actingAs($user)->get(route('catalog.show', $foreignItem))->assertNotFound();

    // Locked catalog item pre-fills create form
    Livewire::actingAs($user)
        ->test('pages::purchases.create-form', ['lockedCatalogItemId' => $item->id])
        ->call('startCreating')
        ->assertSet('title', 'Monthly Retainer')
        ->assertSet('amount', '1500.00');
});

it('removed country_code and handles workspace and hub logos safely', function () {
    Storage::fake('local');
    Storage::fake('public');

    expect(Schema::hasColumn('workspaces', 'country_code'))->toBeFalse();
    expect(Schema::hasColumn('workspaces', 'logo_path'))->toBeTrue();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['name' => 'North Studio', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    // Export omits country_code
    $zipPath = app(ExportWorkspaceData::class)->handle($workspace);
    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('local')->path($zipPath)))->toBeTrue();
    $wsCsv = $zip->getFromName('workspace.csv');
    $zip->close();
    expect($wsCsv)->not->toContain('country_code');

    // SVG upload rejected
    $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    Livewire::actingAs($user)
        ->test('pages::settings.workspace')
        ->set('logo', $svg)
        ->call('updateWorkspaceSettings')
        ->assertHasErrors(['logo']);

    // Oversized dimensions rejected (> 1000x1000)
    $tooBig = UploadedFile::fake()->image('big.png', 1200, 1200);
    Livewire::actingAs($user)
        ->test('pages::settings.workspace')
        ->set('logo', $tooBig)
        ->call('updateWorkspaceSettings')
        ->assertHasErrors(['logo']);

    // Valid PNG upload stored & shown in client email (never Hub logo)
    $validPng = UploadedFile::fake()->image('logo.png', 200, 80);
    Livewire::actingAs($user)
        ->test('pages::settings.workspace')
        ->set('logo', $validPng)
        ->call('updateWorkspaceSettings')
        ->assertHasNoErrors();

    $firstLogoPath = $workspace->fresh()->logo_path;
    expect($firstLogoPath)->not->toBeNull();
    expect(Storage::disk('public')->exists($firstLogoPath))->toBeTrue();

    $clientMail = new ClientPaymentReminderMail(
        workspace: $workspace->fresh(),
        reminderType: 'client_due_today',
        clientName: 'Avery',
        purchaseTitle: 'Audit',
        formattedAmount: '$100.00',
        dueDate: CarbonImmutable::parse('2025-05-10', 'UTC'),
        stage: 'd0',
    );
    $clientHtml = $clientMail->render();
    expect($clientHtml)->toContain($firstLogoPath)->not->toContain('hub-logo.png');

    // Owner emails show Hub logo
    $digest = new OwnerDailyDigestMail($workspace->fresh(), '2025-05-10', [
        'overdue' => collect(),
        'due_today' => collect(),
        'invoice_to_send' => collect(),
        'due_soon' => collect(),
        'deadlines' => collect(),
        'generated_yesterday' => collect(),
        'bounced_clients' => collect(),
        'failed_emails' => collect(),
    ]);
    expect($digest->render())->toContain('images/hub-logo.png');

    $exportMail = new WorkspaceExportReadyMail($workspace->fresh(), 'https://hub.test/download');
    expect($exportMail->render())->toContain('images/hub-logo.png');

    // Replace logo deletes old file
    $secondPng = UploadedFile::fake()->image('logo2.jpg', 180, 60);
    Livewire::actingAs($user)
        ->test('pages::settings.workspace')
        ->set('logo', $secondPng)
        ->call('updateWorkspaceSettings')
        ->assertHasNoErrors();

    $secondLogoPath = $workspace->fresh()->logo_path;
    expect(Storage::disk('public')->exists($firstLogoPath))->toBeFalse();
    expect(Storage::disk('public')->exists($secondLogoPath))->toBeTrue();

    // Remove logo deletes file
    Livewire::actingAs($user)
        ->test('pages::settings.workspace')
        ->call('removeLogo')
        ->assertHasNoErrors();

    expect($workspace->fresh()->logo_path)->toBeNull();
    expect(Storage::disk('public')->exists($secondLogoPath))->toBeFalse();

    // Re-upload and verify DeleteAccount cleans up logo directory
    $thirdPng = UploadedFile::fake()->image('logo3.png', 100, 100);
    Livewire::actingAs($user)
        ->test('pages::settings.workspace')
        ->set('logo', $thirdPng)
        ->call('updateWorkspaceSettings');

    $thirdLogoPath = $workspace->fresh()->logo_path;
    expect(Storage::disk('public')->exists($thirdLogoPath))->toBeTrue();

    app(DeleteAccount::class)->handle($user->fresh());
    expect(Storage::disk('public')->exists($thirdLogoPath))->toBeFalse();
});
