<?php

namespace App\Actions;

use App\Models\Charge;
use App\Models\Purchase;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

class UpdatePurchaseWorkStatus
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function handle(Purchase $purchase, string $newStatus, ?User $actor = null): void
    {
        if ($purchase->type !== 'one_time') {
            return;
        }

        $previousStatus = $purchase->work_status;
        if ($previousStatus === $newStatus) {
            return;
        }

        DB::transaction(function () use ($purchase, $newStatus, $previousStatus, $actor): void {
            $purchase->loadMissing('workspace');
            $workspace = $purchase->workspace;

            $purchase->update(['work_status' => $newStatus]);
            $this->activities->log($workspace, $purchase, 'purchase.work_status_changed', $actor, [
                'from' => $previousStatus,
                'to' => $newStatus,
            ]);

            $deliveryCharge = Charge::withoutGlobalScope('workspace')
                ->where('purchase_id', $purchase->id)
                ->whereIn('kind', [Charge::KIND_FULL, Charge::KIND_BALANCE])
                ->whereNull('paid_at')
                ->whereNull('voided_at')
                ->lockForUpdate()
                ->first();

            if ($deliveryCharge === null) {
                return;
            }

            if ($newStatus === Purchase::WORK_DELIVERED && $deliveryCharge->due_date === null) {
                $today = $workspace->today()->toDateString();
                $deliveryCharge->update(['due_date' => $today]);

                $message = $deliveryCharge->kind === Charge::KIND_BALANCE
                    ? 'Work delivered — balance due'
                    : 'Work delivered — payment due';

                $this->activities->log($workspace, $purchase, 'purchase.delivered', $actor, [
                    'charge_id' => $deliveryCharge->id,
                    'due_date' => $today,
                    'message' => $message,
                ]);
            } elseif ($previousStatus === Purchase::WORK_DELIVERED && $newStatus !== Purchase::WORK_DELIVERED && $deliveryCharge->due_date !== null) {
                $deliveryCharge->update(['due_date' => null]);
            }
        });
    }
}
