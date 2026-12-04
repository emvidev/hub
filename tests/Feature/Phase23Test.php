<?php

use App\Enums\UserType;
use App\Models\Charge;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;

it('seeds a realistic demo workspace without sending mail and renders main pages', function (): void {
    Mail::fake();

    $this->seed(DatabaseSeeder::class);

    Mail::assertNothingSent();

    $owner = User::where('email', 'owner@hub.test')->first();
    expect($owner)->not->toBeNull()
        ->and($owner->type)->toBe(UserType::AppOwner);

    $workspace = Workspace::first();
    expect($workspace)->not->toBeNull()
        ->and($workspace->currency)->toBe('IDR')
        ->and($workspace->timezone)->toBe('Asia/Jakarta');

    $today = $workspace->today()->toDateString();

    $charges = Charge::withoutGlobalScope('workspace')
        ->where('workspace_id', $workspace->id);

    expect((clone $charges)->whereNotNull('paid_at')->exists())->toBeTrue()
        ->and((clone $charges)->whereNull('paid_at')->whereNull('voided_at')->whereDate('due_date', '>', $today)->exists())->toBeTrue()
        ->and((clone $charges)->whereNull('paid_at')->whereNull('voided_at')->whereDate('due_date', $today)->exists())->toBeTrue()
        ->and((clone $charges)->whereNull('paid_at')->whereNull('voided_at')->whereDate('due_date', '<', $today)->exists())->toBeTrue()
        ->and((clone $charges)->whereNull('paid_at')->whereNull('voided_at')->whereNull('due_date')->exists())->toBeTrue();

    $this->actingAs($owner)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Studio Senja');

    $this->actingAs($owner)
        ->get(route('clients.index'))
        ->assertOk()
        ->assertSee('Kopi Nusantara');

    $this->actingAs($owner)
        ->get(route('purchases.index'))
        ->assertOk()
        ->assertSee('Online Storefront Refresh');

    $this->actingAs($owner)
        ->get(route('catalog.index'))
        ->assertOk()
        ->assertSee('Website Maintenance - Care');
});
