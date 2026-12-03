<?php

use App\Actions\ImportClients;
use App\Models\Client;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

it('supports client CRUD, archive, restore, and returns 404 for another workspace client', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $otherWorkspace = Workspace::factory()->create();
    $foreignClient = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $otherWorkspace->id,
        'name' => 'Foreign Client',
    ]);

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('startCreating')
        ->set('name', 'Avery Chen')
        ->set('companyName', 'Kestrel Coffee')
        ->set('email', 'avery@kestrel.test')
        ->call('saveClient')
        ->assertHasNoErrors();

    $client = Client::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->firstOrFail();

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('editClient', $client->id)
        ->set('name', 'Avery Chen Updated')
        ->call('saveClient')
        ->assertHasNoErrors();

    expect($client->fresh()->name)->toBe('Avery Chen Updated');

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('toggleArchive', $client->id);

    expect($client->fresh()->archived_at)->not->toBeNull();

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('toggleArchive', $client->id);

    expect($client->fresh()->archived_at)->toBeNull();

    $this->actingAs($user)
        ->get(route('clients.show', $client))
        ->assertOk()
        ->assertSee('Avery Chen Updated');

    $this->actingAs($user)
        ->get(route('clients.show', $foreignClient))
        ->assertNotFound();
});

it('rejects invalid email, allows missing email, and shows non-blocking duplicate warning', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Existing Client',
        'email' => 'existing@example.com',
    ]);

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->set('name', 'Bad Email Client')
        ->set('email', 'not-an-email')
        ->call('saveClient')
        ->assertHasErrors(['email' => 'email']);

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->set('name', 'No Email Client')
        ->set('email', '')
        ->call('saveClient')
        ->assertHasNoErrors();

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->set('email', 'existing@example.com')
        ->assertSee('A client with a matching name or email already exists in this workspace.');
});

it('imports valid CSV rows, skips invalid and duplicate rows, and respects the client limit', function () {
    config(['plans.free.clients' => 3]);

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['plan' => 'free']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Existing',
        'email' => 'dup@example.com',
    ]);

    $csvContent = implode("\n", [
        'type,name,legal_name,contact_name,email,phone,address,notes',
        'business,Studio A,PT Studio A,Alice,alice@example.com,111,Addr 1,Note 1',
        'business,,Missing Name,NoName,bad@example.com,222,,',
        'business,Studio Dup,,Duplicate,dup@example.com,333,,',
        'business,Studio Bad,,Invalid Email,not-valid-email,444,,',
        'business,Studio B,,Bob,bob@example.com,555,,',
        'business,Studio C,,Charlie,charlie@example.com,666,,',
    ]);

    $file = UploadedFile::fake()->createWithContent('clients.csv', $csvContent);

    $result = app(ImportClients::class)->handle($file->getRealPath(), $workspace);

    expect($result)->toBe([
        'imported' => 2,
        'skipped_duplicates' => 1,
        'skipped_invalid' => 2,
        'skipped_limit' => 1,
    ]);

    expect(Client::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count())->toBe(3);
});

it('imports CSV files with a UTF-8 BOM and semicolon delimiters', function () {
    $workspace = Workspace::factory()->create(['plan' => 'free']);

    $bomCsv = "\xEF\xBB\xBFname,contact_name,email\nBOM Co,BOM Client,bom@example.com";
    $bomFile = UploadedFile::fake()->createWithContent('bom.csv', $bomCsv);

    $bomResult = app(ImportClients::class)->handle($bomFile->getRealPath(), $workspace);
    expect($bomResult['imported'])->toBe(1);

    $semiCsv = "name;contact_name;email;phone\nSemi Co;Semi Client;semi@example.com;+90 555 0000";
    $semiFile = UploadedFile::fake()->createWithContent('semi.csv', $semiCsv);

    $semiResult = app(ImportClients::class)->handle($semiFile->getRealPath(), $workspace);
    expect($semiResult['imported'])->toBe(1);

    $this->assertDatabaseHas('clients', [
        'workspace_id' => $workspace->id,
        'name' => 'BOM Co',
        'contact_name' => 'BOM Client',
        'email' => 'bom@example.com',
    ]);
    $this->assertDatabaseHas('clients', [
        'workspace_id' => $workspace->id,
        'name' => 'Semi Co',
        'contact_name' => 'Semi Client',
        'email' => 'semi@example.com',
    ]);
});
