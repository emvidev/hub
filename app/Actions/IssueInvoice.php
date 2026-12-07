<?php

namespace App\Actions;

use App\Models\Charge;
use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\InvoiceNumberAllocator;
use App\Services\PlanEntitlements;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IssueInvoice
{
    public function __construct(
        private readonly InvoiceNumberAllocator $allocator,
        private readonly SetChargeInvoiceNumber $setInvoiceNumber,
        private readonly ActivityLogger $activities,
        private readonly PlanEntitlements $entitlements,
    ) {}

    public function canIssue(Charge $charge, InvoiceSettings $settings, bool $manual = false): bool
    {
        if (! $settings->enabled) {
            return false;
        }

        $charge->loadMissing([
            'workspace',
            'purchase' => fn ($query) => $query->withoutGlobalScope('workspace'),
        ]);

        if (! $this->entitlements->canIssueHubInvoice($charge->workspace)) {
            return false;
        }

        if (! $manual && ! $charge->purchase->auto_invoice) {
            return false;
        }

        if ($charge->paid_at !== null || $charge->voided_at !== null || $charge->due_date === null) {
            return false;
        }

        if ($charge->invoice_sent_at !== null) {
            return false;
        }

        if ($charge->invoice_number !== null && $charge->invoice_number !== '') {
            return false;
        }

        return ! Invoice::withoutGlobalScope('workspace')
            ->where('charge_id', $charge->id)
            ->where('status', Invoice::STATUS_ISSUED)
            ->exists();
    }

    public function handle(Charge $charge, ?User $actor = null, bool $manual = false): Invoice
    {
        return DB::transaction(function () use ($charge, $actor, $manual): Invoice {
            $locked = Charge::withoutGlobalScope('workspace')
                ->with([
                    'workspace',
                    'purchase' => fn ($query) => $query->withoutGlobalScope('workspace')->with([
                        'client' => fn ($clientQuery) => $clientQuery->withoutGlobalScope('workspace'),
                    ]),
                ])
                ->whereKey($charge->id)
                ->lockForUpdate()
                ->firstOrFail();

            $workspace = $locked->workspace;
            $settings = InvoiceSettings::forWorkspace($workspace);

            if (! $this->canIssue($locked, $settings, $manual)) {
                throw ValidationException::withMessages([
                    'invoice' => __('This payment is not eligible for a Hub invoice.'),
                ]);
            }

            $number = $this->allocator->allocate($workspace);
            $purchase = $locked->purchase;
            $client = $purchase->client;
            $today = $workspace->today();

            $effectiveTemplate = $this->entitlements->allowsStyle($workspace, $settings->template)
                ? $settings->template
                : InvoiceSettings::TEMPLATE_PAYMENT_FIRST;

            $paymentDetails = $locked->paymentDetails($workspace);

            $snapshot = [
                'template' => $effectiveTemplate,
                'hub_branding' => $this->entitlements->showsHubBranding($workspace),
                'business_name' => $settings->business_name ?: $workspace->name,
                'business_address' => $settings->business_address,
                'business_phone' => $settings->business_phone,
                'registration_number' => $settings->registration_number,
                'contact_email' => $workspace->contact_email,
                'logo_path' => $workspace->logo_path,
                'show_logo' => $settings->show_logo,
                'brand_color' => $workspace->brand_color ?: Workspace::INK_ACCENT,
                'client_name' => $client->name,
                'client_address' => $client->address,
                'client_contact_name' => $client->contact_name,
                'client_email' => $client->email,
                'purchase_title' => $purchase->title,
                'line_label' => $this->resolveLineLabel($locked, $purchase),
                'amount_minor' => $locked->amount_minor,
                'currency' => $locked->currency,
                'payment_instructions' => $paymentDetails['instructions'],
                'payment_link' => $paymentDetails['link'],
                'footer_note' => $settings->footer_note,
            ];

            $invoice = Invoice::withoutGlobalScope('workspace')->create([
                'workspace_id' => $workspace->id,
                'charge_id' => $locked->id,
                'number' => $number,
                'issued_on' => $today->toDateString(),
                'due_date' => $locked->due_date !== null ? CarbonImmutable::parse($locked->due_date)->toDateString() : null,
                'snapshot' => $snapshot,
                'status' => Invoice::STATUS_ISSUED,
                'sent_at' => null,
                'created_by' => $actor?->id,
            ]);

            $this->setInvoiceNumber->handle($locked, $number, $actor);

            $this->activities->log($workspace, $purchase, 'invoice.issued', $actor, [
                'invoice_id' => $invoice->id,
                'charge_id' => $locked->id,
                'number' => $number,
            ]);

            return $invoice;
        });
    }

    private function resolveLineLabel(Charge $charge, Purchase $purchase): string
    {
        if ($purchase->type === 'recurring' && $charge->period_start !== null && $charge->period_end !== null) {
            return CarbonImmutable::parse($charge->period_start)->format('M j').' – '.CarbonImmutable::parse($charge->period_end)->format('M j, Y');
        }

        return $charge->kindLabel() ?? __('Full payment');
    }
}
