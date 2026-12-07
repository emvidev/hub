<?php

namespace App\Actions;

use App\Mail\ProPaymentMismatchMail;
use App\Models\AdminAction;
use App\Models\PlanPayment;
use App\Models\User;
use App\Services\DokuClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ReconcilePlanPayment
{
    public function __construct(
        private readonly DokuClient $doku,
        private readonly ActivateProFromPayment $activatePro,
    ) {}

    /**
     * @return array{status: string, message: string, pro_until: ?CarbonImmutable}
     */
    public function handle(PlanPayment $payment, ?User $adminActor = null): array
    {
        if (! $this->doku->isConfigured()) {
            return [
                'status' => 'error',
                'message' => __('DOKU is not configured.'),
                'pro_until' => null,
            ];
        }

        $isStale = CarbonImmutable::parse($payment->expires_at)->addMinutes(30)->isPast();

        try {
            $result = $this->doku->checkOrderStatus($payment->order_number);
        } catch (Throwable $e) {
            Log::warning('DOKU status reconciliation failed.', [
                'order_number' => $payment->order_number,
                'error' => $e->getMessage(),
            ]);

            if ($isStale) {
                $payment->update(['status' => PlanPayment::STATUS_EXPIRED]);
                $outcome = ['status' => 'expired', 'message' => __('Expired'), 'pro_until' => null];
            } else {
                $outcome = ['status' => 'error', 'message' => $e->getMessage(), 'pro_until' => null];
            }

            $this->logAdminAction($payment, $adminActor, $outcome['status'], $outcome['message']);

            return $outcome;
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

                $outcome = ['status' => 'mismatch', 'message' => __('Amount mismatch — not activated.'), 'pro_until' => null];
                $this->logAdminAction($payment, $adminActor, $outcome['status'], $outcome['message']);

                return $outcome;
            }

            $this->activatePro->handle($payment, $result['payment_channel']);
            $fresh = $payment->fresh() ?? $payment;
            $proUntil = $fresh->pro_until !== null ? CarbonImmutable::parse($fresh->pro_until) : null;
            $dateFormatted = $proUntil?->timezone('Asia/Jakarta')->format('M j, Y') ?? '—';

            $outcome = [
                'status' => 'paid',
                'message' => __('Paid, Pro activated until :date', ['date' => $dateFormatted]),
                'pro_until' => $proUntil,
            ];
            $this->logAdminAction($payment, $adminActor, 'paid', $outcome['message']);

            return $outcome;
        }

        if ($result['status'] === 'FAILED') {
            $payment->update(['status' => PlanPayment::STATUS_FAILED]);
            $outcome = ['status' => 'failed', 'message' => __('Failed'), 'pro_until' => null];
            $this->logAdminAction($payment, $adminActor, 'failed', $outcome['message']);

            return $outcome;
        }

        if ($isStale) {
            $payment->update(['status' => PlanPayment::STATUS_EXPIRED]);
            $outcome = ['status' => 'expired', 'message' => __('Expired'), 'pro_until' => null];
            $this->logAdminAction($payment, $adminActor, 'expired', $outcome['message']);

            return $outcome;
        }

        $outcome = ['status' => 'pending', 'message' => __('Still pending at DOKU'), 'pro_until' => null];
        $this->logAdminAction($payment, $adminActor, 'pending', $outcome['message']);

        return $outcome;
    }

    private function logAdminAction(PlanPayment $payment, ?User $adminActor, string $resultStatus, string $message): void
    {
        if (! $adminActor instanceof User) {
            return;
        }

        AdminAction::create([
            'admin_user_id' => $adminActor->id,
            'action' => 'payment.checked',
            'subject_type' => PlanPayment::class,
            'subject_id' => $payment->id,
            'note' => $message,
            'meta' => [
                'order_number' => $payment->order_number,
                'result' => $resultStatus,
            ],
            'created_at' => now(),
        ]);
    }
}
