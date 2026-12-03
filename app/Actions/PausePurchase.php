<?php

namespace App\Actions;

use App\Models\Charge;
use App\Models\Purchase;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

class PausePurchase
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function handle(Purchase $purchase, User $actor): Purchase
    {
        return DB::transaction(function () use ($purchase, $actor): Purchase {
            $locked = Purchase::withoutGlobalScope('workspace')
                ->with('workspace')
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->type !== 'recurring' || $locked->status !== 'active') {
                return $locked;
            }

            $pauseDay = $locked->workspace->today()->toDateString();

            $forecasts = Charge::withoutGlobalScope('workspace')
                ->where('purchase_id', $locked->id)
                ->whereNull('paid_at')
                ->whereNull('voided_at')
                ->whereDate('due_date', '>=', $pauseDay)
                ->lockForUpdate()
                ->get();

            foreach ($forecasts as $charge) {
                $sequence = $charge->sequence;
                $chargeId = $charge->id;
                $charge->delete();

                $this->activities->log($locked->workspace, $locked, 'charge.removed', $actor, [
                    'charge_id' => $chargeId,
                    'sequence' => $sequence,
                ]);
            }

            $locked->update([
                'status' => 'paused',
                'paused_at' => now(),
                'resumed_at' => null,
            ]);

            $this->activities->log($locked->workspace, $locked, 'purchase.paused', $actor);

            return $locked->fresh() ?? $locked;
        });
    }
}
