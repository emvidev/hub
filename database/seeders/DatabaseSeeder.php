<?php

namespace Database\Seeders;

use App\Actions\CancelPurchase;
use App\Actions\CreatePurchase;
use App\Actions\MarkChargePaid;
use App\Actions\PausePurchase;
use App\Actions\SetChargeInvoiceNumber;
use App\Actions\UpdatePurchaseWorkStatus;
use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DatabaseSeeder cannot run in production.');

            return;
        }

        $owner = User::factory()->appOwner()->create([
            'name' => 'Raka Pratama',
            'email' => 'owner@hub.test',
        ]);

        $workspace = Workspace::factory()->create([
            'name' => 'Studio Senja',
            'currency' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'contact_email' => 'billing@studiosenja.example.test',
            'brand_color' => '#0f172a',
            'payment_instructions' => "Bank BCA (Demo)\nNo. Rek: 000-123-4567\na.n. Studio Senja",
            'client_reminders_enabled' => true,
            'client_reminders_enabled_at' => now()->subDays(60),
            'digest_enabled' => true,
            'invoice_reminders_enabled' => true,
        ]);
        $workspace->users()->attach($owner->id, ['role' => 'owner']);

        $currentWorkspace = app(CurrentWorkspace::class);
        $currentWorkspace->set($workspace);

        try {
            $today = $workspace->today();
            $clients = $this->seedClients($workspace);
            $catalog = $this->seedCatalog($workspace);
            $recurring = $this->seedRecurringPurchases($workspace, $owner, $clients, $catalog, $today);
            $oneTime = $this->seedOneTimePurchases($workspace, $owner, $clients, $catalog, $today);

            $this->seedInvoicesAndEmails($workspace, $owner, $clients, array_merge($recurring, $oneTime), $today);
        } finally {
            $currentWorkspace->clear();
        }
    }

    /**
     * @return array<string, Client>
     */
    private function seedClients(Workspace $workspace): array
    {
        return [
            'kopi' => Client::factory()->create([
                'workspace_id' => $workspace->id,
                'name' => 'Kopi Nusantara',
                'address' => "Jl. Kemang Raya No. 42\nJakarta Selatan 12730",
                'contact_name' => 'Nadya Putri',
                'email' => 'nadya@kopinusantara.example.test',
                'phone' => '+62 812-3456-7801',
                'reminders_enabled' => true,
            ]),
            'batik' => Client::factory()->create([
                'workspace_id' => $workspace->id,
                'name' => 'Batik Prambanan',
                'address' => "Jl. Malioboro No. 88\nYogyakarta 55271",
                'contact_name' => 'Bagus Santoso',
                'email' => 'bagus@batikprambanan.example.test',
                'phone' => '+62 813-2244-5502',
                'reminders_enabled' => true,
            ]),
            'kuliner' => Client::factory()->create([
                'workspace_id' => $workspace->id,
                'name' => 'Dapur Kemangi',
                'address' => "Jl. Braga No. 19\nBandung 40111",
                'contact_name' => 'Sinta Dewi',
                'email' => 'sinta@dapurkemangi.example.test',
                'phone' => '+62 811-7788-9903',
                'reminders_enabled' => true,
            ]),
            'arsitek' => Client::factory()->create([
                'workspace_id' => $workspace->id,
                'name' => 'Ruang Karya Arsitek',
                'address' => "Jl. Dharmawangsa IV No. 7\nJakarta Selatan 12160",
                'contact_name' => 'Dimas Wijaya',
                'email' => 'dimas@ruangkarya.example.test',
                'phone' => '+62 815-9900-1104',
                'reminders_enabled' => true,
            ]),
            'klinik' => Client::factory()->create([
                'workspace_id' => $workspace->id,
                'name' => 'Klinik Sehat Sentosa',
                'address' => "Jl. Diponegoro No. 105\nSurabaya 60241",
                'contact_name' => 'dr. Maya Kusuma',
                'email' => 'maya@kliniksentosa.example.test',
                'phone' => '+62 817-3322-4405',
                'reminders_enabled' => true,
            ]),
            'bounced' => Client::factory()->bounced()->create([
                'workspace_id' => $workspace->id,
                'name' => 'Toko Kayu Jati',
                'address' => "Jl. Ahmad Yani No. 14\nSemarang 50132",
                'contact_name' => 'Hendra Gunawan',
                'email' => 'hendra@kayujati.example.test',
                'phone' => '+62 818-5566-7706',
                'reminders_enabled' => true,
                'email_bounced_at' => now()->subDays(4),
            ]),
            'muted' => Client::factory()->create([
                'workspace_id' => $workspace->id,
                'name' => 'Bengkel Maju Jaya',
                'address' => "Jl. Soekarno-Hatta No. 210\nMalang 65142",
                'contact_name' => 'Budi Hartono',
                'email' => 'budi@majujaya.example.test',
                'phone' => '+62 819-4433-2207',
                'reminders_enabled' => false,
            ]),
            'archived' => Client::factory()->archived()->create([
                'workspace_id' => $workspace->id,
                'name' => 'Galeri Pelangi',
                'address' => "Jl. Ubud Raya No. 31\nGianyar 80571",
                'contact_name' => 'Larasati Ayu',
                'email' => 'laras@galeripelangi.example.test',
                'phone' => '+62 816-1122-3308',
                'archived_at' => now()->subDays(14),
            ]),
        ];
    }

    /**
     * @return array<string, CatalogItem>
     */
    private function seedCatalog(Workspace $workspace): array
    {
        return [
            'maintenance_monthly' => CatalogItem::factory()->recurring('monthly')->create([
                'workspace_id' => $workspace->id,
                'name' => 'Website Maintenance - Care',
                'description' => 'Monthly WordPress updates, uptime monitoring, security scans, and daily backups.',
                'default_price_minor' => Currency::toMinor('750000', 'IDR'),
            ]),
            'seo_monthly' => CatalogItem::factory()->recurring('monthly')->create([
                'workspace_id' => $workspace->id,
                'name' => 'Local SEO & Content',
                'description' => 'Monthly search optimization, Google Business updates, and reporting.',
                'default_price_minor' => Currency::toMinor('1500000', 'IDR'),
            ]),
            'hosting_yearly' => CatalogItem::factory()->recurring('yearly')->create([
                'workspace_id' => $workspace->id,
                'name' => 'Managed Cloud Hosting',
                'description' => 'Annual managed cloud server, SSL renewal, and priority support.',
                'default_price_minor' => Currency::toMinor('3600000', 'IDR'),
            ]),
            'website_build' => CatalogItem::factory()->create([
                'workspace_id' => $workspace->id,
                'name' => 'Company Profile Website',
                'description' => 'Custom responsive company website with CMS and contact integration.',
                'default_price_minor' => Currency::toMinor('8500000', 'IDR'),
            ]),
            'website_fix' => CatalogItem::factory()->create([
                'workspace_id' => $workspace->id,
                'name' => 'Website Fix & Optimization',
                'description' => 'Malware cleanup, speed optimization, and urgent bug fixes.',
                'default_price_minor' => Currency::toMinor('999000', 'IDR'),
            ]),
        ];
    }

    /**
     * @param  array<string, Client>  $clients
     * @param  array<string, CatalogItem>  $catalog
     * @return array<string, Purchase>
     */
    private function seedRecurringPurchases(
        Workspace $workspace,
        User $owner,
        array $clients,
        array $catalog,
        CarbonImmutable $today,
    ): array {
        $createPurchase = app(CreatePurchase::class);
        $markPaid = app(MarkChargePaid::class);
        $pausePurchase = app(PausePurchase::class);
        $cancelPurchase = app(CancelPurchase::class);

        $upcomingPurchase = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['kopi']->id,
            'catalog_item_id' => $catalog['maintenance_monthly']->id,
            'title' => 'Website Care — Kopi Nusantara',
            'description' => 'Monthly care retainer for kopinusantara.example.test',
            'type' => 'recurring',
            'amount_minor' => $catalog['maintenance_monthly']->default_price_minor,
            'frequency' => 'monthly',
            'anchor_date' => $today->subMonthsNoOverflow(2)->addDays(3)->toDateString(),
            'client_reminders_enabled' => true,
        ]);
        $this->markChargesBeforeDatePaid($upcomingPurchase, $today, $owner, $markPaid);

        $dueTodayPurchase = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['batik']->id,
            'catalog_item_id' => $catalog['seo_monthly']->id,
            'title' => 'Local SEO — Batik Prambanan',
            'description' => 'Monthly local search growth package.',
            'type' => 'recurring',
            'amount_minor' => $catalog['seo_monthly']->default_price_minor,
            'frequency' => 'monthly',
            'anchor_date' => $today->subMonthsNoOverflow(1)->toDateString(),
            'client_reminders_enabled' => true,
        ]);
        $this->markChargesBeforeDatePaid($dueTodayPurchase, $today, $owner, $markPaid);

        $overdueShortPurchase = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['kuliner']->id,
            'catalog_item_id' => $catalog['maintenance_monthly']->id,
            'title' => 'Website Care — Dapur Kemangi',
            'description' => 'Monthly website maintenance & menu updates.',
            'type' => 'recurring',
            'amount_minor' => $catalog['maintenance_monthly']->default_price_minor,
            'frequency' => 'monthly',
            'anchor_date' => $today->subMonthsNoOverflow(1)->subDays(3)->toDateString(),
            'client_reminders_enabled' => true,
        ]);
        $this->markChargesBeforeDatePaid($overdueShortPurchase, $today->subDays(4), $owner, $markPaid);

        $overdueLongPurchase = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['bounced']->id,
            'catalog_item_id' => $catalog['hosting_yearly']->id,
            'title' => 'Annual Cloud Hosting — Toko Kayu Jati',
            'description' => 'Yearly managed server & domain renewal.',
            'type' => 'recurring',
            'amount_minor' => $catalog['hosting_yearly']->default_price_minor,
            'frequency' => 'yearly',
            'anchor_date' => $today->subDays(12)->toDateString(),
            'client_reminders_enabled' => true,
        ]);

        $pausedPurchase = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['muted']->id,
            'catalog_item_id' => $catalog['seo_monthly']->id,
            'title' => 'Local SEO — Bengkel Maju Jaya',
            'description' => 'Paused while client renovates branch.',
            'type' => 'recurring',
            'amount_minor' => $catalog['seo_monthly']->default_price_minor,
            'frequency' => 'monthly',
            'anchor_date' => $today->subMonthsNoOverflow(1)->addDays(7)->toDateString(),
            'client_reminders_enabled' => false,
        ]);
        $this->markChargesBeforeDatePaid($pausedPurchase, $today, $owner, $markPaid);
        $pausedPurchase = $pausePurchase->handle($pausedPurchase, $owner);

        $cancelledPurchase = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['archived']->id,
            'catalog_item_id' => $catalog['maintenance_monthly']->id,
            'title' => 'Website Care — Galeri Pelangi',
            'description' => 'Ended after seasonal exhibition.',
            'type' => 'recurring',
            'amount_minor' => $catalog['maintenance_monthly']->default_price_minor,
            'frequency' => 'monthly',
            'anchor_date' => $today->subDays(20)->toDateString(),
            'client_reminders_enabled' => true,
        ]);
        $this->markChargesBeforeDatePaid($cancelledPurchase, $today, $owner, $markPaid);
        $cancelledPurchase = $cancelPurchase->handle($cancelledPurchase, $owner);

        return [
            'upcoming' => $upcomingPurchase,
            'due_today' => $dueTodayPurchase,
            'overdue_short' => $overdueShortPurchase,
            'overdue_long' => $overdueLongPurchase,
            'paused' => $pausedPurchase,
            'cancelled' => $cancelledPurchase,
        ];
    }

    /**
     * @param  array<string, Client>  $clients
     * @param  array<string, CatalogItem>  $catalog
     * @return array<string, Purchase>
     */
    private function seedOneTimePurchases(
        Workspace $workspace,
        User $owner,
        array $clients,
        array $catalog,
        CarbonImmutable $today,
    ): array {
        $createPurchase = app(CreatePurchase::class);
        $updateWorkStatus = app(UpdatePurchaseWorkStatus::class);
        $markPaid = app(MarkChargePaid::class);

        $fullInProgress = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['arsitek']->id,
            'catalog_item_id' => $catalog['website_fix']->id,
            'title' => 'Speed Optimization — Ruang Karya',
            'description' => 'Image compression, caching, and Core Web Vitals tuning.',
            'type' => 'one_time',
            'payment_terms' => Purchase::TERMS_FULL,
            'amount_minor' => $catalog['website_fix']->default_price_minor,
            'work_status' => Purchase::WORK_IN_PROGRESS,
            'deadline' => $today->addDays(10)->toDateString(),
            'client_reminders_enabled' => true,
        ]);

        $depositPaidInProgress = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['klinik']->id,
            'catalog_item_id' => $catalog['website_build']->id,
            'title' => 'Clinic Portal Website',
            'description' => 'Company profile + doctor schedule page.',
            'type' => 'one_time',
            'payment_terms' => Purchase::TERMS_DEPOSIT,
            'deposit_amount_minor' => Currency::toMinor('3000000', 'IDR'),
            'deposit_due_date' => $today->subDays(5)->toDateString(),
            'amount_minor' => $catalog['website_build']->default_price_minor,
            'work_status' => Purchase::WORK_IN_PROGRESS,
            'deadline' => $today->addDays(14)->toDateString(),
            'client_reminders_enabled' => true,
        ]);
        $depositCharge = $depositPaidInProgress->charges()->where('kind', Charge::KIND_DEPOSIT)->first();
        if ($depositCharge !== null) {
            $markPaid->handle($depositCharge, $owner);
        }

        $deliveredDueToday = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['kopi']->id,
            'catalog_item_id' => $catalog['website_build']->id,
            'title' => 'Online Storefront Refresh',
            'description' => 'Updated product catalogue and checkout flow.',
            'type' => 'one_time',
            'payment_terms' => Purchase::TERMS_DEPOSIT,
            'deposit_amount_minor' => Currency::toMinor('2500000', 'IDR'),
            'deposit_due_date' => $today->subDays(14)->toDateString(),
            'amount_minor' => Currency::toMinor('6500000', 'IDR'),
            'work_status' => Purchase::WORK_IN_PROGRESS,
            'client_reminders_enabled' => true,
        ]);
        $deliveredDeposit = $deliveredDueToday->charges()->where('kind', Charge::KIND_DEPOSIT)->first();
        if ($deliveredDeposit !== null) {
            $markPaid->handle($deliveredDeposit, $owner);
        }
        $updateWorkStatus->handle($deliveredDueToday, Purchase::WORK_DELIVERED, $owner);

        $deliveredBalanceOverdue = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['batik']->id,
            'catalog_item_id' => $catalog['website_build']->id,
            'title' => 'Lookbook Microsite',
            'description' => 'Seasonal batik collection showcase.',
            'type' => 'one_time',
            'payment_terms' => Purchase::TERMS_DEPOSIT,
            'deposit_amount_minor' => Currency::toMinor('1500000', 'IDR'),
            'deposit_due_date' => $today->subDays(20)->toDateString(),
            'amount_minor' => Currency::toMinor('4500000', 'IDR'),
            'work_status' => Purchase::WORK_IN_PROGRESS,
            'client_reminders_enabled' => true,
        ]);
        $overdueDeposit = $deliveredBalanceOverdue->charges()->where('kind', Charge::KIND_DEPOSIT)->first();
        if ($overdueDeposit !== null) {
            $markPaid->handle($overdueDeposit, $owner);
        }
        $updateWorkStatus->handle($deliveredBalanceOverdue, Purchase::WORK_DELIVERED, $owner);
        $overdueBalance = $deliveredBalanceOverdue->charges()->where('kind', Charge::KIND_BALANCE)->first();
        if ($overdueBalance !== null) {
            $overdueBalance->update(['due_date' => $today->subDays(5)->toDateString()]);
        }

        $fullyPaidDelivered = $createPurchase->handle($workspace, $owner, [
            'client_id' => $clients['kuliner']->id,
            'catalog_item_id' => $catalog['website_fix']->id,
            'title' => 'Menu QR Landing Page',
            'description' => 'Fast mobile menu page for dine-in tables.',
            'type' => 'one_time',
            'payment_terms' => Purchase::TERMS_FULL,
            'amount_minor' => Currency::toMinor('1250000', 'IDR'),
            'work_status' => Purchase::WORK_IN_PROGRESS,
            'client_reminders_enabled' => true,
        ]);
        $updateWorkStatus->handle($fullyPaidDelivered, Purchase::WORK_DELIVERED, $owner);
        $fullCharge = $fullyPaidDelivered->charges()->first();
        if ($fullCharge !== null) {
            $markPaid->handle($fullCharge, $owner);
        }

        return [
            'full_in_progress' => $fullInProgress,
            'deposit_paid_in_progress' => $depositPaidInProgress,
            'delivered_due_today' => $deliveredDueToday,
            'delivered_balance_overdue' => $deliveredBalanceOverdue,
            'fully_paid_delivered' => $fullyPaidDelivered,
        ];
    }

    /**
     * @param  array<string, Client>  $clients
     * @param  array<string, Purchase>  $purchases
     */
    private function seedInvoicesAndEmails(
        Workspace $workspace,
        User $owner,
        array $clients,
        array $purchases,
        CarbonImmutable $today,
    ): void {
        $setInvoiceNumber = app(SetChargeInvoiceNumber::class);

        $upcomingCharge = $purchases['upcoming']->charges()->whereNull('paid_at')->first();
        if ($upcomingCharge !== null) {
            $setInvoiceNumber->handle($upcomingCharge, 'INV-2026-001', $owner);
            $upcomingCharge->update([
                'invoice_sent_at' => now()->subDays(2),
            ]);
            EmailLog::factory()->create([
                'workspace_id' => $workspace->id,
                'type' => EmailLog::TYPE_CLIENT_INVOICE,
                'charge_id' => $upcomingCharge->id,
                'client_id' => $clients['kopi']->id,
                'recipient_email' => $clients['kopi']->email,
                'attachment_name' => 'INV-2026-001.pdf',
                'dedupe_key' => 'seed-invoice-'.$upcomingCharge->id,
                'provider_message_id' => 'seed-'.Str::random(12),
                'status' => 'delivered',
                'sent_at' => now()->subDays(2),
            ]);
        }

        $dueTodayCharge = $purchases['due_today']->charges()->whereNull('paid_at')->first();
        if ($dueTodayCharge !== null) {
            $setInvoiceNumber->handle($dueTodayCharge, 'INV-2026-002', $owner);
            EmailLog::factory()->create([
                'workspace_id' => $workspace->id,
                'type' => 'client_due_soon',
                'charge_id' => $dueTodayCharge->id,
                'client_id' => $clients['batik']->id,
                'recipient_email' => $clients['batik']->email,
                'dedupe_key' => 'seed-due-soon-'.$dueTodayCharge->id,
                'provider_message_id' => 'seed-'.Str::random(12),
                'status' => 'delivered',
                'sent_at' => now()->subDays(3),
            ]);
        }

        $overdueShortCharge = $purchases['overdue_short']->charges()->whereNull('paid_at')->first();
        if ($overdueShortCharge !== null) {
            $setInvoiceNumber->handle($overdueShortCharge, 'INV-2026-003', $owner);
            $overdueShortCharge->update([
                'invoice_sent_at' => now()->subDays(6),
            ]);
            EmailLog::factory()->create([
                'workspace_id' => $workspace->id,
                'type' => 'client_overdue_1',
                'charge_id' => $overdueShortCharge->id,
                'client_id' => $clients['kuliner']->id,
                'recipient_email' => $clients['kuliner']->email,
                'dedupe_key' => 'seed-overdue-'.$overdueShortCharge->id,
                'provider_message_id' => 'seed-'.Str::random(12),
                'status' => 'sent',
                'sent_at' => now()->subDays(1),
            ]);
        }

        $overdueLongCharge = $purchases['overdue_long']->charges()->whereNull('paid_at')->first();
        if ($overdueLongCharge !== null) {
            $setInvoiceNumber->handle($overdueLongCharge, 'INV-2026-004', $owner);
            EmailLog::factory()->create([
                'workspace_id' => $workspace->id,
                'type' => 'client_due_today',
                'charge_id' => $overdueLongCharge->id,
                'client_id' => $clients['bounced']->id,
                'recipient_email' => $clients['bounced']->email,
                'dedupe_key' => 'seed-bounced-'.$overdueLongCharge->id,
                'provider_message_id' => 'seed-'.Str::random(12),
                'status' => 'bounced',
                'failure_reason' => '550 5.1.1 The email account that you tried to reach does not exist.',
                'sent_at' => $today->subDays(4)->setTime(8, 0),
            ]);
        }
    }

    private function markChargesBeforeDatePaid(
        Purchase $purchase,
        CarbonImmutable $beforeDate,
        User $owner,
        MarkChargePaid $markPaid,
    ): void {
        $charges = $purchase->charges()
            ->whereNull('paid_at')
            ->whereNull('voided_at')
            ->whereDate('due_date', '<', $beforeDate->toDateString())
            ->get();

        foreach ($charges as $charge) {
            $markPaid->handle($charge, $owner);
        }
    }
}
