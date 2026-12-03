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
            $locked = Purchase::withoutGlobalScope('workspace')
                ->with('workspace')
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->type !== 'recurring' || $locked->status !== 'paused') {
                return $locked;
            }

            $locked->update([
                'status' => 'active',
                'resumed_at' => now(),
            ]);

            $this->activities->log($locked->workspace, $locked, 'purchase.resumed', $actor);
            $this->generator->generateForPurchase($locked, actor: $actor);

            return $locked->fresh() ?? $locked;
        });
    }
}
