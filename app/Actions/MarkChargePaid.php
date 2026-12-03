<?php

namespace App\Actions;

use App\Models\Charge;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarkChargePaid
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

            if ($locked->voided_at !== null) {
                throw ValidationException::withMessages([
                    'charge' => __('Voided charges cannot be marked as paid.'),
                ]);
            }

            if ($locked->paid_at !== null) {
                return $locked;
            }

            $locked->update([
                'paid_at' => now(),
                'paid_by' => $actor->id,
            ]);

            EmailLog::withoutGlobalScope('workspace')
                ->where('charge_id', $locked->id)
                ->where('status', 'queued')
                ->update(['status' => 'skipped']);

            $this->activities->log($locked->workspace, $locked->purchase, 'charge.marked_paid', $actor, [
                'charge_id' => $locked->id,
                'sequence' => $locked->sequence,
                'amount_minor' => $locked->amount_minor,
            ]);

            return $locked->fresh() ?? $locked;
        });
    }
}
