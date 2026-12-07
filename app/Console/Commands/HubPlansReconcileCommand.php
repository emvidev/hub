<?php

namespace App\Console\Commands;

use App\Actions\ReconcilePlanPayment;
use App\Models\PlanPayment;
use App\Services\DokuClient;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class HubPlansReconcileCommand extends Command
{
    protected $signature = 'hub:plans:reconcile';

    protected $description = 'Reconcile pending DOKU Pro payments and expire stale ones.';

    public function handle(DokuClient $doku, ReconcilePlanPayment $reconcile): int
    {
        if (! $doku->isConfigured()) {
            return self::SUCCESS;
        }

        PlanPayment::query()
            ->where('status', PlanPayment::STATUS_PENDING)
            ->where('created_at', '<=', CarbonImmutable::now()->subMinutes(5))
            ->each(fn (PlanPayment $payment): array => $reconcile->handle($payment));

        return self::SUCCESS;
    }
}
