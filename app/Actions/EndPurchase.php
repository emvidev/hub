<?php

namespace App\Actions;

use App\Models\Purchase;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

class EndPurchase
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function handle(Purchase $purchase, User $actor): Purchase
    {
        return DB::transaction(function () use ($purchase, $actor): Purchase {
            $purchase->loadMissing('workspace');

            if ($purchase->status === 'ended') {
                return $purchase;
            }

            $purchase->update(['status' => 'ended']);
            $this->activities->log($purchase->workspace, $purchase, 'purchase.ended', $actor);

            return $purchase->fresh() ?? $purchase;
        });
    }
}
