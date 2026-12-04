<?php

namespace App\Actions;

use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\ChargeGenerator;
use App\Services\PlanEntitlements;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreatePurchase
{
    public function __construct(
        private readonly PlanEntitlements $entitlements,
        private readonly ChargeGenerator $generator,
        private readonly ActivityLogger $activities,
        private readonly SetChargeInvoiceNumber $setInvoiceNumber,
    ) {}

    /**
     * @param  array{
     *   client_id?: ?string,
     *   inline_client?: array{name: string, contact_name?: ?string, email?: ?string}|null,
     *   catalog_item_id?: ?string,
     *   title: string,
     *   description?: ?string,
     *   type: 'one_time'|'recurring',
     *   payment_terms?: ?string,
     *   deposit_amount_minor?: ?int,
     *   deposit_due_date?: ?string,
     *   amount_minor: int,
     *   work_status?: ?string,
     *   due_date?: ?string,
     *   invoice_number?: ?string,
     *   deadline?: ?string,
     *   frequency?: ?string,
     *   anchor_date?: ?string,
     *   end_date?: ?string,
     *   client_reminders_enabled?: bool,
     *   auto_invoice?: bool,
     *   internal_notes?: ?string,
     * }  $data
     */
    public function handle(Workspace $workspace, User $actor, array $data): Purchase
    {
        if (! $this->entitlements->canCreate($workspace, 'active_purchases')) {
            $limit = $this->entitlements->limit($workspace, 'active_purchases');

            throw ValidationException::withMessages([
                'title' => __('You have reached the Free plan limit of :limit active purchases.', ['limit' => $limit]),
            ]);
        }

        return DB::transaction(function () use ($workspace, $actor, $data): Purchase {
            $clientId = $data['client_id'] ?? null;

            if ($clientId === null && isset($data['inline_client'])) {
                if (! $this->entitlements->canCreate($workspace, 'clients')) {
                    $limit = $this->entitlements->limit($workspace, 'clients');

                    throw ValidationException::withMessages([
                        'inlineClientName' => __('You have reached the Free plan limit of :limit active clients.', ['limit' => $limit]),
                    ]);
                }

                $client = Client::withoutGlobalScope('workspace')->create([
                    'workspace_id' => $workspace->id,
                    'name' => $data['inline_client']['name'],
                    'contact_name' => ($data['inline_client']['contact_name'] ?? '') !== '' ? $data['inline_client']['contact_name'] : null,
                    'email' => ($data['inline_client']['email'] ?? '') !== '' ? $data['inline_client']['email'] : null,
                ]);
                $clientId = $client->id;
            } else {
                $client = Client::withoutGlobalScope('workspace')
                    ->where('workspace_id', $workspace->id)
                    ->whereKey($clientId)
                    ->firstOrFail();
                $clientId = $client->id;
            }

            $catalogItemId = null;
            if (! empty($data['catalog_item_id'])) {
                $catalogItem = CatalogItem::withoutGlobalScope('workspace')
                    ->where('workspace_id', $workspace->id)
                    ->whereKey($data['catalog_item_id'])
                    ->firstOrFail();
                $catalogItemId = $catalogItem->id;
            }

            $isOneTime = $data['type'] === 'one_time';
            $paymentTerms = $isOneTime
                ? (($data['payment_terms'] ?? Purchase::TERMS_FULL) === Purchase::TERMS_DEPOSIT ? Purchase::TERMS_DEPOSIT : Purchase::TERMS_FULL)
                : null;
            $workStatus = $isOneTime ? ($data['work_status'] ?? Purchase::WORK_NOT_STARTED) : null;

            $depositAmountMinor = null;
            if ($isOneTime && $paymentTerms === Purchase::TERMS_DEPOSIT) {
                $depositAmountMinor = (int) ($data['deposit_amount_minor'] ?? 0);
                if ($depositAmountMinor <= 0 || $depositAmountMinor >= $data['amount_minor']) {
                    throw ValidationException::withMessages([
                        'depositAmount' => __('Deposit must be greater than 0 and less than the total amount.'),
                    ]);
                }
            }

            $purchase = Purchase::withoutGlobalScope('workspace')->create([
                'workspace_id' => $workspace->id,
                'client_id' => $clientId,
                'catalog_item_id' => $catalogItemId,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'],
                'payment_terms' => $paymentTerms,
                'amount_minor' => $data['amount_minor'],
                'currency' => $workspace->currency,
                'status' => 'active',
                'work_status' => $workStatus,
                'deadline' => $isOneTime ? ($data['deadline'] ?? null) : null,
                'frequency' => $isOneTime ? null : ($data['frequency'] ?? 'monthly'),
                'anchor_date' => $isOneTime ? null : ($data['anchor_date'] ?? null),
                'end_date' => $isOneTime ? null : ($data['end_date'] ?? null),
                'client_reminders_enabled' => $data['client_reminders_enabled'] ?? true,
                'auto_invoice' => $data['auto_invoice'] ?? true,
                'internal_notes' => $data['internal_notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->activities->log($workspace, $purchase, 'purchase.created', $actor, [
                'type' => $purchase->type,
                'amount_minor' => $purchase->amount_minor,
            ]);

            if ($isOneTime) {
                $today = $workspace->today()->toDateString();
                $deliveryDueDate = $workStatus === Purchase::WORK_DELIVERED ? $today : null;

                if ($paymentTerms === Purchase::TERMS_DEPOSIT && $depositAmountMinor !== null) {
                    $depositDueDate = ! empty($data['deposit_due_date'])
                        ? CarbonImmutable::parse($data['deposit_due_date'], $workspace->timezone)->toDateString()
                        : $today;

                    $depositCharge = Charge::withoutGlobalScope('workspace')->create([
                        'workspace_id' => $workspace->id,
                        'purchase_id' => $purchase->id,
                        'sequence' => 0,
                        'kind' => Charge::KIND_DEPOSIT,
                        'amount_minor' => $depositAmountMinor,
                        'currency' => $workspace->currency,
                        'due_date' => $depositDueDate,
                    ]);

                    $balanceCharge = Charge::withoutGlobalScope('workspace')->create([
                        'workspace_id' => $workspace->id,
                        'purchase_id' => $purchase->id,
                        'sequence' => 1,
                        'kind' => Charge::KIND_BALANCE,
                        'amount_minor' => $purchase->amount_minor - $depositAmountMinor,
                        'currency' => $workspace->currency,
                        'due_date' => $deliveryDueDate,
                    ]);

                    $this->activities->log($workspace, $purchase, 'charge.generated', $actor, [
                        'charge_id' => $depositCharge->id,
                        'sequence' => 0,
                        'due_date' => $depositDueDate,
                    ]);
                    $this->activities->log($workspace, $purchase, 'charge.generated', $actor, [
                        'charge_id' => $balanceCharge->id,
                        'sequence' => 1,
                        'due_date' => $deliveryDueDate,
                    ]);
                } else {
                    $fullCharge = Charge::withoutGlobalScope('workspace')->create([
                        'workspace_id' => $workspace->id,
                        'purchase_id' => $purchase->id,
                        'sequence' => 0,
                        'kind' => Charge::KIND_FULL,
                        'amount_minor' => $purchase->amount_minor,
                        'currency' => $workspace->currency,
                        'due_date' => $deliveryDueDate,
                    ]);

                    $this->activities->log($workspace, $purchase, 'charge.generated', $actor, [
                        'charge_id' => $fullCharge->id,
                        'sequence' => 0,
                        'due_date' => $deliveryDueDate,
                    ]);
                }
            } else {
                $this->generator->generateForPurchase($purchase, actor: $actor);
            }

            if ($isOneTime && isset($data['invoice_number']) && trim((string) $data['invoice_number']) !== '') {
                $charge = $purchase->charges()->first();
                if ($charge !== null) {
                    $this->setInvoiceNumber->handle($charge, (string) $data['invoice_number'], $actor);
                }
            }

            return $purchase->fresh(['client', 'charges']) ?? $purchase;
        });
    }
}
