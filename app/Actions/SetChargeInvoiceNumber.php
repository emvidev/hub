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
        $nextValue = $trimmed !== '' ? $trimmed : null;
        $previous = $charge->invoice_number;

        $charge->forceFill(['invoice_number' => $nextValue])->save();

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
