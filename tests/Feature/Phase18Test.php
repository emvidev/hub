<?php

use App\Actions\ExportWorkspaceData;
use App\Actions\ImportClients;
use App\Jobs\SendClientReminderJob;
use App\Mail\ClientPaymentReminderMail;
use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('creates and edits a client with business and person in charge fields', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('startCreating')
        ->set('name', 'Kopi Senja')
        ->set('address', 'Jl. Kemang Raya No. 12, Jakarta')
        ->set('contactName', 'Rani Putri')
        ->set('email', 'rani@kopisenja.test')
        ->set('phone', '+62 812 1111 2222')
        ->call('saveClient')
        ->assertHasNoErrors();

    $client = Client::withoutGlobalScope('workspace')
        ->where('workspace_id', $workspace->id)
        ->where('name', 'Kopi Senja')
        ->firstOrFail();

    expect($client->address)->toBe('Jl. Kemang Raya No. 12, Jakarta')
        ->and($client->contact_name)->toBe('Rani Putri')
        ->and($client->email)->toBe('rani@kopisenja.test')
        ->and($client->phone)->toBe('+62 812 1111 2222')
        ->and($client->displayName())->toBe('Kopi Senja')
        ->and($client->greetingName())->toBe('Rani Putri')
        ->and($client->secondaryLabel())->toBe('Rani Putri');

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('editClient', $client->id)
        ->set('name', 'Kopi Senja Updated')
        ->set('contactName', '')
        ->call('saveClient')
        ->assertHasNoErrors();

    $client->refresh();

    expect($client->name)->toBe('Kopi Senja Updated')
        ->and($client->contact_name)->toBeNull()
        ->and($client->greetingName())->toBe('Kopi Senja Updated')
        ->and($client->secondaryLabel())->toBe('rani@kopisenja.test');
});

it('greets the person in charge in reminder emails and falls back to business name when blank', function () {
    Mail::fake();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'client_reminders_enabled' => true,
        'contact_email' => 'owner@studio.test',
    ]);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $item = CatalogItem::factory()->create(['workspace_id' => $workspace->id]);

    $withPic = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Studio Barat',
        'contact_name' => 'Budi Santoso',
        'email' => 'budi@studiobarat.test',
    ]);

    $withoutPic = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Kopi Timur',
        'contact_name' => null,
        'email' => 'billing@kopitimur.test',
    ]);

    $purchase1 = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $withPic->id,
        'catalog_item_id' => $item->id,
    ]);
    $charge1 = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase1->id,
        'due_date' => now()->addDays(2)->toDateString(),
        'paid_at' => null,
        'voided_at' => null,
    ]);
    $log1 = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_soon',
        'charge_id' => $charge1->id,
        'client_id' => $withPic->id,
        'recipient_email' => 'budi@studiobarat.test',
        'dedupe_key' => "phase19_pic:{$charge1->id}",
        'status' => 'queued',
    ]);

    app()->call([new SendClientReminderJob($log1->id), 'handle']);

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail): bool {
        return $mail->hasTo('budi@studiobarat.test')
            && $mail->clientName === 'Budi Santoso';
    });

    Mail::fake();

    $purchase2 = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $withoutPic->id,
        'catalog_item_id' => $item->id,
    ]);
    $charge2 = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase2->id,
        'due_date' => now()->addDays(2)->toDateString(),
        'paid_at' => null,
        'voided_at' => null,
    ]);
    $log2 = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_soon',
        'charge_id' => $charge2->id,
        'client_id' => $withoutPic->id,
        'recipient_email' => 'billing@kopitimur.test',
        'dedupe_key' => "phase19_fallback:{$charge2->id}",
        'status' => 'queued',
    ]);

    app()->call([new SendClientReminderJob($log2->id), 'handle']);

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail): bool {
        return $mail->hasTo('billing@kopitimur.test')
            && $mail->clientName === 'Kopi Timur';
    });
});

it('imports and exports simplified CSV columns and serves the updated template', function () {
    Storage::fake('local');
    config()->set('hub.export_disk', 'local');

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $response = $this->actingAs($user)->get(route('clients.template'));
    $response->assertOk();
    expect($response->getContent())->toContain('name,address,contact_name,email,phone,notes');

    $csv = implode("\n", [
        'name,address,contact_name,email,phone,notes',
        'Warung Nusantara,Jl. Melati 1,Sari Dewi,sari@warung.test,+628111,VIP',
    ]);

    $file = UploadedFile::fake()->createWithContent('clients.csv', $csv);
    $result = app(ImportClients::class)->handle($file->getRealPath(), $workspace);

    expect($result['imported'])->toBe(1);

    $client = Client::withoutGlobalScope('workspace')->where('name', 'Warung Nusantara')->firstOrFail();

    expect($client->address)->toBe('Jl. Melati 1')
        ->and($client->contact_name)->toBe('Sari Dewi')
        ->and($client->email)->toBe('sari@warung.test')
        ->and($client->phone)->toBe('+628111')
        ->and($client->notes)->toBe('VIP');

    $zipPath = app(ExportWorkspaceData::class)->handle($workspace);
    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('local')->path($zipPath)))->toBeTrue();
    $exportedClients = (string) $zip->getFromName('clients.csv');
    $zip->close();

    expect($exportedClients)->toContain('id,name,address,contact_name,email,phone,notes,reminders_enabled,email_bounced_at,archived_at,created_at')
        ->and($exportedClients)->toContain('Warung Nusantara');
});

it('matches contact_name in client search', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Client::factory()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Alpha Retail',
        'contact_name' => 'Dewi Lestari',
    ]);
    Client::factory()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Beta Bakery',
        'contact_name' => 'Jonas Lindqvist',
    ]);

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->set('search', 'Dewi Lestari')
        ->assertSee('Alpha Retail')
        ->assertDontSee('Beta Bakery');
});
