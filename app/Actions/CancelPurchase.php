<?php

namespace App\Actions;

use App\Models\Charge;
use App\Models\Purchase;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

class CancelPurchase
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function handle(Purchase $purchase, User $actor): Purchase
    {
        return DB::transaction(function () use ($purchase, $actor): Purchase {
            $purchase->loadMissing('workspace');

            if ($purchase->status === 'cancelled') {
                return $purchase;
            }

            $today = $purchase->workspace->today()->toDateString();

            $futureUnpaid = Charge::withoutGlobalScope('workspace')
                ->where('purchase_id', $purchase->id)
                ->whereNull('paid_at')
                ->whereNull('voided_at')
                ->whereDate('due_date', '>=', $today)
                ->get();

            foreach ($futureUnpaid as $charge) {
                $charge->update(['voided_at' => now()]);
                $this->activities->log($purchase->workspace, $purchase, 'charge.voided', $actor, [
                    'charge_id' => $charge->id,
                    'sequence' => $charge->sequence,
                ]);
            }

            $purchase->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            $this->activities->log($purchase->workspace, $purchase, 'purchase.cancelled', $actor);

            return $purchase->fresh() ?? $purchase;
        });
    }
}
