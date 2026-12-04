<?php

namespace App\Actions;

use App\Models\Invoice;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

class VoidInvoice
{
    public function __construct(
        private readonly ActivityLogger $activities,
    ) {}

    public function handle(Invoice $invoice, ?User $actor = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $actor): Invoice {
            $locked = Invoice::withoutGlobalScope('workspace')
                ->with([
                    'workspace',
                    'charge' => fn ($query) => $query->withoutGlobalScope('workspace'),
                    'charge.purchase' => fn ($query) => $query->withoutGlobalScope('workspace'),
                ])
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isVoid()) {
                return $locked;
            }

            $locked->update([
                'status' => Invoice::STATUS_VOID,
                'voided_at' => now(),
            ]);

            $charge = $locked->charge;
            if ($charge !== null && $charge->invoice_number === $locked->number) {
                $charge->forceFill([
                    'invoice_number' => null,
                    'invoice_number_set_at' => null,
                ])->save();
            }

            if ($charge?->purchase !== null) {
                $this->activities->log($locked->workspace, $charge->purchase, 'invoice.voided', $actor, [
                    'invoice_id' => $locked->id,
                    'charge_id' => $locked->charge_id,
                    'number' => $locked->number,
                ]);
            }

            return $locked->fresh() ?? $locked;
        });
    }
}
