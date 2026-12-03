<?php

namespace App\Actions;

use App\Models\Purchase;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ChargeGenerator;
use Illuminate\Support\Facades\DB;

class EndPurchase
{
    public function __construct(
        private readonly ChargeGenerator $generator,
        private readonly ActivityLogger $activities,
    ) {}

    public function handle(Purchase $purchase, User $actor): Purchase
    {
        return DB::transaction(function () use ($purchase, $actor): Purchase {
            $purchase->loadMissing('workspace');

            if ($purchase->status === 'ended') {
                return $purchase;
            }

            if ($purchase->type === 'recurring') {
                $this->generator->voidForecasts($purchase, $purchase->workspace->today(), $actor);
            }

            $purchase->update(['status' => 'ended']);
            $this->activities->log($purchase->workspace, $purchase, 'purchase.ended', $actor);

            return $purchase->fresh() ?? $purchase;
        });
    }
}
