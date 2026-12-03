<?php

namespace App\Actions;

use App\Models\CatalogItem;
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
     *   inline_client?: array{type?: string, name: string, contact_name?: ?string, email?: ?string}|null,
     *   catalog_item_id?: ?string,
     *   title: string,
     *   description?: ?string,
     *   type: 'one_time'|'recurring',
     *   amount_minor: int,
     *   work_status?: ?string,
     *   due_date?: ?string,
     *   invoice_number?: ?string,
     *   deadline?: ?string,
     *   frequency?: ?string,
     *   anchor_date?: ?string,
     *   end_date?: ?string,
     *   client_reminders_enabled?: bool,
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

                $inlineType = $data['inline_client']['type'] ?? Client::TYPE_BUSINESS;
                $client = Client::withoutGlobalScope('workspace')->create([
                    'workspace_id' => $workspace->id,
                    'type' => in_array($inlineType, Client::TYPES, true) ? $inlineType : Client::TYPE_BUSINESS,
                    'name' => $data['inline_client']['name'],
                    'contact_name' => $inlineType === Client::TYPE_BUSINESS && ($data['inline_client']['contact_name'] ?? '') !== '' ? $data['inline_client']['contact_name'] : null,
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

            $purchase = Purchase::withoutGlobalScope('workspace')->create([
                'workspace_id' => $workspace->id,
                'client_id' => $clientId,
                'catalog_item_id' => $catalogItemId,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'],
                'amount_minor' => $data['amount_minor'],
                'currency' => $workspace->currency,
                'status' => 'active',
                'work_status' => $isOneTime ? ($data['work_status'] ?? 'not_started') : null,
                'deadline' => $isOneTime ? ($data['deadline'] ?? null) : null,
                'frequency' => $isOneTime ? null : ($data['frequency'] ?? 'monthly'),
                'anchor_date' => $isOneTime ? null : ($data['anchor_date'] ?? null),
                'end_date' => $isOneTime ? null : ($data['end_date'] ?? null),
                'client_reminders_enabled' => $data['client_reminders_enabled'] ?? true,
                'internal_notes' => $data['internal_notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->activities->log($workspace, $purchase, 'purchase.created', $actor, [
                'type' => $purchase->type,
                'amount_minor' => $purchase->amount_minor,
            ]);

            $oneTimeDueDate = $isOneTime && ! empty($data['due_date'])
                ? CarbonImmutable::parse($data['due_date'], $workspace->timezone)->startOfDay()
                : null;

            $this->generator->generateForPurchase($purchase, oneTimeDueDate: $oneTimeDueDate, actor: $actor);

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
