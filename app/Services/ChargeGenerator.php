<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ChargeGenerator
{
    public function __construct(
        private readonly ChargeScheduler $scheduler,
        private readonly ActivityLogger $activities,
    ) {}

    public function generateForPurchase(
        Purchase $purchase,
        ?CarbonImmutable $horizon = null,
        ?CarbonImmutable $oneTimeDueDate = null,
        ?User $actor = null,
    ): int {
        $purchase->loadMissing('workspace');
        $workspace = $purchase->workspace;
        $effectiveHorizon = $horizon ?? $workspace->today()->addDays(35);

        return DB::transaction(function () use ($purchase, $workspace, $effectiveHorizon, $oneTimeDueDate, $actor): int {
            $lockedPurchase = Purchase::withoutGlobalScope('workspace')
                ->with('workspace')
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPurchase === null || ! in_array($lockedPurchase->status, ['active', 'paused'], true)) {
                return 0;
            }

            $maxSequence = Charge::withoutGlobalScope('workspace')
                ->where('purchase_id', $lockedPurchase->id)
                ->max('sequence');

            $startSequence = $maxSequence !== null ? ((int) $maxSequence + 1) : 0;

            $entries = $this->scheduler->scheduleFor($lockedPurchase, $effectiveHorizon, $oneTimeDueDate, $startSequence);
            $createdCount = 0;

            foreach ($entries as $entry) {
                $charge = Charge::withoutGlobalScope('workspace')->firstOrCreate(
                    [
                        'purchase_id' => $lockedPurchase->id,
                        'sequence' => $entry['sequence'],
                    ],
                    [
                        'workspace_id' => $workspace->id,
                        'kind' => $lockedPurchase->type === 'recurring' ? Charge::KIND_RECURRING : Charge::KIND_FULL,
                        'amount_minor' => $lockedPurchase->amount_minor,
                        'currency' => $lockedPurchase->currency,
                        'due_date' => $entry['due_date']?->toDateString(),
                        'period_start' => $entry['period_start']?->toDateString(),
                        'period_end' => $entry['period_end']?->toDateString(),
                    ],
                );

                if ($charge->wasRecentlyCreated) {
                    $createdCount++;
                    $this->activities->log($workspace, $lockedPurchase, 'charge.generated', $actor, [
                        'charge_id' => $charge->id,
                        'sequence' => $charge->sequence,
                        'due_date' => $charge->due_date !== null ? CarbonImmutable::parse($charge->due_date)->toDateString() : null,
                    ]);
                }
            }

            if ($lockedPurchase->type === 'recurring'
                && $lockedPurchase->status === 'active'
                && $lockedPurchase->end_date !== null
                && $workspace->today()->gt(CarbonImmutable::parse($lockedPurchase->end_date, $workspace->timezone))
            ) {
                $lockedPurchase->update(['status' => 'ended']);
                $this->activities->log($workspace, $lockedPurchase, 'purchase.ended', $actor);
            }

            return $createdCount;
        });
    }

    public function voidForecasts(Purchase $purchase, CarbonImmutable $fromDate, ?User $actor = null): int
    {
        $purchase->loadMissing('workspace');

        return DB::transaction(function () use ($purchase, $fromDate, $actor): int {
            $forecasts = Charge::withoutGlobalScope('workspace')
                ->where('purchase_id', $purchase->id)
                ->whereNull('paid_at')
                ->whereNull('voided_at')
                ->whereDate('due_date', '>=', $fromDate->toDateString())
                ->lockForUpdate()
                ->get();

            foreach ($forecasts as $charge) {
                $charge->update(['voided_at' => now()]);
                $this->activities->log($purchase->workspace, $purchase, 'charge.voided', $actor, [
                    'charge_id' => $charge->id,
                    'sequence' => $charge->sequence,
                ]);
            }

            return $forecasts->count();
        });
    }

    public function generateForWorkspace(Workspace $workspace, ?CarbonImmutable $horizon = null): int
    {
        $generated = 0;

        Purchase::query()
            ->where('type', 'recurring')
            ->where('status', 'active')
            ->chunkById(100, function ($purchases) use (&$generated, $horizon): void {
                foreach ($purchases as $purchase) {
                    $generated += $this->generateForPurchase($purchase, $horizon);
                }
            });

        return $generated;
    }
}
