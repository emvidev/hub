<?php

namespace App\Console\Commands;

use App\Actions\ActivateProFromPayment;
use App\Mail\ProPaymentMismatchMail;
use App\Models\PlanPayment;
use App\Services\DokuClient;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class HubPlansReconcileCommand extends Command
{
    protected $signature = 'hub:plans:reconcile';

    protected $description = 'Reconcile pending DOKU Pro payments and expire stale ones.';

    public function handle(DokuClient $doku, ActivateProFromPayment $activatePro): int
    {
        if (! $doku->isConfigured()) {
            return self::SUCCESS;
        }

        PlanPayment::query()
            ->where('status', PlanPayment::STATUS_PENDING)
            ->where('created_at', '<=', CarbonImmutable::now()->subMinutes(5))
            ->each(function (PlanPayment $payment) use ($doku, $activatePro): void {
                $isStale = CarbonImmutable::parse($payment->expires_at)->addMinutes(30)->isPast();

                try {
                    $result = $doku->checkOrderStatus($payment->order_number);
                } catch (Throwable $e) {
                    Log::warning('DOKU status reconciliation failed.', [
                        'order_number' => $payment->order_number,
                        'error' => $e->getMessage(),
                    ]);

                    if ($isStale) {
                        $payment->update(['status' => PlanPayment::STATUS_EXPIRED]);
                    }

                    return;
                }

                if ($result['status'] === 'SUCCESS') {
                    if ($result['amount_idr'] !== null && $result['amount_idr'] !== $payment->amount_idr) {
                        Log::error('DOKU reconcile amount mismatch.', [
                            'order_number' => $payment->order_number,
                            'expected_amount_idr' => $payment->amount_idr,
                            'received_amount_idr' => $result['amount_idr'],
                        ]);

                        $adminEmail = config('hub.admin_email');
                        if (is_string($adminEmail) && $adminEmail !== '') {
                            Mail::to($adminEmail)->send(new ProPaymentMismatchMail($payment, $result['amount_idr']));
                        }

                        return;
                    }

                    $activatePro->handle($payment, $result['payment_channel']);

                    return;
                }

                if ($result['status'] === 'FAILED') {
                    $payment->update(['status' => PlanPayment::STATUS_FAILED]);

                    return;
                }

                if ($isStale) {
                    $payment->update(['status' => PlanPayment::STATUS_EXPIRED]);
                }
            });

        return self::SUCCESS;
    }
}
