<?php

namespace App\Actions;

use App\Models\Charge;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

class MarkChargeUnpaid
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function handle(Charge $charge, User $actor): Charge
    {
        return DB::transaction(function () use ($charge, $actor): Charge {
            $locked = Charge::withoutGlobalScope('workspace')
                ->with(['workspace', 'purchase' => fn ($query) => $query->withoutGlobalScope('workspace')])
                ->whereKey($charge->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->paid_at === null) {
                return $locked;
            }

            $locked->update([
                'paid_at' => null,
                'paid_by' => null,
            ]);

            $this->activities->log($locked->workspace, $locked->purchase, 'charge.marked_unpaid', $actor, [
                'charge_id' => $locked->id,
                'sequence' => $locked->sequence,
            ]);

            return $locked->fresh() ?? $locked;
        });
    }
}
