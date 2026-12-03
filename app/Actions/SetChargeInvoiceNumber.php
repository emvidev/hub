<?php

namespace App\Actions;

use App\Models\Charge;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Validation\ValidationException;

class SetChargeInvoiceNumber
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function handle(Charge $charge, ?string $invoiceNumber, ?User $actor = null): string
    {
        if ($charge->voided_at !== null) {
            throw ValidationException::withMessages([
                'invoiceNumber' => __('Voided payments cannot have an invoice number.'),
            ]);
        }

        $trimmed = trim((string) $invoiceNumber);
        if (mb_strlen($trimmed) > 50) {
            throw ValidationException::withMessages([
                'invoiceNumber' => __('The invoice number field must not be greater than 50 characters.'),
            ]);
        }

        $nextValue = $trimmed !== '' ? $trimmed : null;
        $previous = $charge->invoice_number;

        if ($nextValue === $previous) {
            return (string) $previous;
        }

        $charge->forceFill([
            'invoice_number' => $nextValue,
            'invoice_number_set_at' => $nextValue !== null ? now() : null,
        ])->save();

        $charge->loadMissing('purchase.workspace');

        $this->activityLogger->log(
            workspace: $charge->purchase->workspace,
            subject: $charge->purchase,
            event: 'charge.invoice_number_set',
            actor: $actor,
            properties: [
                'charge_id' => $charge->id,
                'old' => $previous,
                'new' => $nextValue,
            ],
        );

        return (string) $previous;
    }
}
