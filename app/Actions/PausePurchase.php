<?php

namespace App\Actions;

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
            $purchase->loadMissing('workspace');

            if ($purchase->type !== 'recurring' || $purchase->status !== 'active') {
                return $purchase;
            }

            $purchase->update([
                'status' => 'paused',
                'paused_at' => now(),
                'resumed_at' => null,
            ]);

            $this->activities->log($purchase->workspace, $purchase, 'purchase.paused', $actor);

            return $purchase->fresh() ?? $purchase;
        });
    }
}
