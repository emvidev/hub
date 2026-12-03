<?php

namespace Database\Seeders;

use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DatabaseSeeder cannot run in production.');

            return;
        }

        $owner = User::factory()->create([
            'name' => 'Demo Owner',
            'email' => 'owner@hub.test',
        ]);

        $workspace = Workspace::factory()->create([
            'name' => 'Northstar Studio',
            'currency' => 'USD',
            'timezone' => 'UTC',
            'contact_email' => 'billing@northstar.test',
        ]);
        $workspace->users()->attach($owner->id, ['role' => 'owner']);

        $clientOne = Client::factory()->create([
            'workspace_id' => $workspace->id,
            'type' => Client::TYPE_BUSINESS,
            'name' => 'Kestrel Coffee',
            'legal_name' => 'PT Kestrel Coffee Roasters',
            'contact_name' => 'Avery Chen',
            'contact_role' => 'Finance',
            'email' => 'avery@kestrel.test',
        ]);

        $clientTwo = Client::factory()->create([
            'workspace_id' => $workspace->id,
            'type' => Client::TYPE_BUSINESS,
            'name' => 'Alder & Co.',
            'contact_name' => 'Maren Lind',
            'email' => 'maren@alder.test',
        ]);

        $retainer = CatalogItem::factory()->recurring('monthly')->create([
            'workspace_id' => $workspace->id,
            'name' => 'Website Care Retainer',
            'default_price_minor' => 35000,
        ]);

        $paidPurchase = Purchase::factory()->create([
            'workspace_id' => $workspace->id,
            'client_id' => $clientOne->id,
            'title' => 'Brand Identity Refresh',
            'amount_minor' => 240000,
            'work_status' => 'completed',
            'created_by' => $owner->id,
        ]);
        Charge::factory()->paid()->create([
            'workspace_id' => $workspace->id,
            'purchase_id' => $paidPurchase->id,
            'amount_minor' => 240000,
            'due_date' => now()->subDays(5)->toDateString(),
            'paid_by' => $owner->id,
        ]);

        $overduePurchase = Purchase::factory()->create([
            'workspace_id' => $workspace->id,
            'client_id' => $clientTwo->id,
            'title' => 'Landing Page Build',
            'amount_minor' => 150000,
            'work_status' => 'in_progress',
            'created_by' => $owner->id,
        ]);
        Charge::factory()->overdue()->create([
            'workspace_id' => $workspace->id,
            'purchase_id' => $overduePurchase->id,
            'amount_minor' => 150000,
        ]);

        $recurringPurchase = Purchase::factory()->recurring('monthly')->create([
            'workspace_id' => $workspace->id,
            'client_id' => $clientOne->id,
            'catalog_item_id' => $retainer->id,
            'title' => 'Website Care Retainer',
            'amount_minor' => 35000,
            'anchor_date' => now()->addDays(5)->toDateString(),
            'created_by' => $owner->id,
        ]);
        Charge::factory()->create([
            'workspace_id' => $workspace->id,
            'purchase_id' => $recurringPurchase->id,
            'sequence' => 0,
            'amount_minor' => 35000,
            'due_date' => now()->addDays(5)->toDateString(),
            'period_start' => now()->addDays(5)->toDateString(),
            'period_end' => now()->addDays(5)->addMonthNoOverflow()->subDay()->toDateString(),
        ]);
    }
}
