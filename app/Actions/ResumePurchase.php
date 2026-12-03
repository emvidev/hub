<?php

namespace App\Actions;

use App\Models\Purchase;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ChargeGenerator;
use Illuminate\Support\Facades\DB;

class ResumePurchase
{
    public function __construct(
        private readonly ChargeGenerator $generator,
        private readonly ActivityLogger $activities,
    ) {}

    public function handle(Purchase $purchase, User $actor): Purchase
    {
        return DB::transaction(function () use ($purchase, $actor): Purchase {
            $purchase->loadMissing('workspace');

            if ($purchase->type !== 'recurring' || $purchase->status !== 'paused') {
                return $purchase;
            }

            $purchase->update([
                'status' => 'active',
                'resumed_at' => now(),
            ]);

            $this->activities->log($purchase->workspace, $purchase, 'purchase.resumed', $actor);
            $this->generator->generateForPurchase($purchase, actor: $actor);

            return $purchase->fresh() ?? $purchase;
        });
    }
}
