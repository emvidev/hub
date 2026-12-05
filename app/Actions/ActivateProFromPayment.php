<?php

namespace App\Actions;

use App\Mail\ProPaymentReceiptMail;
use App\Models\PlanPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class ActivateProFromPayment
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function handle(PlanPayment $payment, ?string $paymentChannel = null): bool
    {
        return DB::transaction(function () use ($payment, $paymentChannel): bool {
            $lockedPayment = PlanPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status === PlanPayment::STATUS_PAID || $lockedPayment->workspace_id === null) {
                return false;
            }

            $workspace = Workspace::query()->lockForUpdate()->findOrFail($lockedPayment->workspace_id);

            $base = ($workspace->plan === 'pro' && $workspace->plan_expires_at !== null && CarbonImmutable::parse($workspace->plan_expires_at)->isFuture())
                ? CarbonImmutable::parse($workspace->plan_expires_at)
                : CarbonImmutable::now();

            $proUntil = $base->addMonthsNoOverflow($lockedPayment->months);
            $paidAt = CarbonImmutable::now();
            $channel = $paymentChannel !== null && $paymentChannel !== ''
                ? mb_substr($paymentChannel, 0, 50)
                : null;

            $lockedPayment->update([
                'status' => PlanPayment::STATUS_PAID,
                'paid_at' => $paidAt,
                'payment_channel' => $channel,
                'pro_until' => $proUntil,
            ]);

            $workspace->forceFill([
                'plan' => 'pro',
                'plan_expires_at' => $proUntil,
            ])->save();

            $actor = $lockedPayment->user ?? $workspace;
            $this->activities->log($workspace, $actor, 'plan.pro_activated', properties: [
                'pro_until' => $proUntil->timezone($workspace->timezone)->format('M j, Y'),
                'order_number' => $lockedPayment->order_number,
                'months' => $lockedPayment->months,
            ]);

            $this->queueReceiptMail($lockedPayment->fresh() ?? $lockedPayment, $workspace);

            return true;
        });
    }

    private function queueReceiptMail(PlanPayment $payment, Workspace $workspace): void
    {
        $owners = $workspace->users()
            ->wherePivot('role', 'owner')
            ->get()
            ->filter(fn (User $owner): bool => $owner->email !== '');

        $payer = $payment->user;
        $toEmail = ($payer instanceof User && $payer->email !== '')
            ? $payer->email
            : $owners->first()?->email;

        if (! is_string($toEmail) || $toEmail === '') {
            return;
        }

        $ccEmails = $owners
            ->pluck('email')
            ->filter(fn (string $email): bool => strcasecmp($email, $toEmail) !== 0)
            ->unique()
            ->values()
            ->all();

        $mailer = Mail::to($toEmail);
        if ($ccEmails !== []) {
            $mailer->cc($ccEmails);
        }

        $mailer->queue(new ProPaymentReceiptMail($payment, $workspace));
    }
}
