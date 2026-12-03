<?php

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
use Livewire\Livewire;

it('creates and edits business and individual clients and clears business fields when switching to individual', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('startCreating')
        ->set('clientType', Client::TYPE_BUSINESS)
        ->set('name', 'Kopi Senja')
        ->set('address', 'Jl. Kemang Raya No. 12, Jakarta')
        ->set('contactName', 'Rani Putri')
        ->set('contactRole', 'Finance')
        ->set('email', 'rani@kopisenja.test')
        ->set('phone', '+62 812 1111 2222')
        ->set('legalName', 'PT Kopi Senja Nusantara')
        ->set('taxId', '01.234.567.8-901.000')
        ->set('billingSameAsBusiness', false)
        ->set('billingAddress', 'Jl. Sudirman Kav. 50, Jakarta')
        ->call('saveClient')
        ->assertHasNoErrors();

    $business = Client::withoutGlobalScope('workspace')
        ->where('workspace_id', $workspace->id)
        ->where('name', 'Kopi Senja')
        ->firstOrFail();

    expect($business->type)->toBe(Client::TYPE_BUSINESS)
        ->and($business->isBusiness())->toBeTrue()
        ->and($business->legal_name)->toBe('PT Kopi Senja Nusantara')
        ->and($business->tax_id)->toBe('01.234.567.8-901.000')
        ->and($business->address)->toBe('Jl. Kemang Raya No. 12, Jakarta')
        ->and($business->billing_address)->toBe('Jl. Sudirman Kav. 50, Jakarta')
        ->and($business->billingAddress())->toBe('Jl. Sudirman Kav. 50, Jakarta')
        ->and($business->contact_name)->toBe('Rani Putri')
        ->and($business->contact_role)->toBe('Finance')
        ->and($business->displayName())->toBe('Kopi Senja')
        ->and($business->greetingName())->toBe('Rani Putri')
        ->and($business->secondaryLabel())->toBe('Rani Putri');

    // Switch that client from Business to Individual and verify business-only fields are cleared
    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('editClient', $business->id)
        ->set('clientType', Client::TYPE_INDIVIDUAL)
        ->set('name', 'Rani Putri')
        ->call('saveClient')
        ->assertHasNoErrors();

    $business->refresh();

    expect($business->type)->toBe(Client::TYPE_INDIVIDUAL)
        ->and($business->isBusiness())->toBeFalse()
        ->and($business->legal_name)->toBeNull()
        ->and($business->tax_id)->toBeNull()
        ->and($business->billing_address)->toBeNull()
        ->and($business->contact_name)->toBeNull()
        ->and($business->contact_role)->toBeNull()
        ->and($business->greetingName())->toBe('Rani Putri')
        ->and($business->secondaryLabel())->toBe('rani@kopisenja.test');
});

it('falls back billingAddress to business address when billing_address is null', function () {
    $workspace = Workspace::factory()->create();
    $client = Client::factory()->business()->create([
        'workspace_id' => $workspace->id,
        'address' => 'Jl. Merdeka No. 10',
        'billing_address' => null,
    ]);

    expect($client->billingAddress())->toBe('Jl. Merdeka No. 10');

    $client->update(['billing_address' => 'PO Box 99']);
    expect($client->fresh()->billingAddress())->toBe('PO Box 99');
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

    $withPic = Client::factory()->business()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Studio Barat',
        'contact_name' => 'Budi Santoso',
        'email' => 'budi@studiobarat.test',
    ]);

    $withoutPic = Client::factory()->business()->create([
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
        'dedupe_key' => "phase18_pic:{$charge1->id}",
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
        'dedupe_key' => "phase18_fallback:{$charge2->id}",
        'status' => 'queued',
    ]);

    app()->call([new SendClientReminderJob($log2->id), 'handle']);

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail): bool {
        return $mail->hasTo('billing@kopitimur.test')
            && $mail->clientName === 'Kopi Timur';
    });
});

it('imports Phase 18 CSV columns and serves the updated template header', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $response = $this->actingAs($user)->get(route('clients.template'));
    $response->assertOk();
    expect($response->getContent())->toContain('type,name,legal_name,tax_id,address,billing_address,contact_name,contact_role,email,phone,notes');

    $csv = implode("\n", [
        'type,name,legal_name,tax_id,address,billing_address,contact_name,contact_role,email,phone,notes',
        'business,Warung Nusantara,PT Warung Nusantara,01.111.222.3-444.000,Jl. Melati 1,Jl. Anggrek 2,Sari Dewi,Accounting,sari@warung.test,+628111,VIP',
        'individual,Avery Chen,,,,,,,"avery@chen.test",+628222,Freelancer',
    ]);

    $file = UploadedFile::fake()->createWithContent('clients.csv', $csv);
    $result = app(ImportClients::class)->handle($file->getRealPath(), $workspace);

    expect($result['imported'])->toBe(2);

    $biz = Client::withoutGlobalScope('workspace')->where('name', 'Warung Nusantara')->firstOrFail();
    $ind = Client::withoutGlobalScope('workspace')->where('name', 'Avery Chen')->firstOrFail();

    expect($biz->type)->toBe(Client::TYPE_BUSINESS)
        ->and($biz->legal_name)->toBe('PT Warung Nusantara')
        ->and($biz->tax_id)->toBe('01.111.222.3-444.000')
        ->and($biz->address)->toBe('Jl. Melati 1')
        ->and($biz->billing_address)->toBe('Jl. Anggrek 2')
        ->and($biz->contact_name)->toBe('Sari Dewi')
        ->and($biz->contact_role)->toBe('Accounting')
        ->and($biz->email)->toBe('sari@warung.test')
        ->and($ind->type)->toBe(Client::TYPE_INDIVIDUAL)
        ->and($ind->legal_name)->toBeNull()
        ->and($ind->contact_name)->toBeNull();
});

it('matches legal_name and contact_name in client search and supports factory states', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $biz = Client::factory()->business()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Alpha Retail',
        'legal_name' => 'PT Alpha Retailindo Abadi',
        'contact_name' => 'Dewi Lestari',
    ]);
    $ind = Client::factory()->individual()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Jonas Lindqvist',
    ]);

    expect($biz->type)->toBe(Client::TYPE_BUSINESS)
        ->and($ind->type)->toBe(Client::TYPE_INDIVIDUAL);

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->set('search', 'Retailindo')
        ->assertSee('Alpha Retail')
        ->assertDontSee('Jonas Lindqvist')
        ->set('search', 'Dewi Lestari')
        ->assertSee('Alpha Retail')
        ->assertDontSee('Jonas Lindqvist');
});
