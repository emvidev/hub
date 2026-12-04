<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

class ReminderPlanner
{
    /**
     * Plan reminder stage for a single charge on the given workspace local day.
     *
     * @return ?array{type: string, stage: string, dedupe_key: string, charge: Charge}
     */
    public function planForCharge(Charge $charge, CarbonImmutable $today, int $sentOverdueCount = 0): ?array
    {
        if (! $this->isEligible($charge)) {
            return null;
        }

        $workspace = $charge->workspace;
        $dueDay = CarbonImmutable::parse($charge->due_date, $workspace->timezone)->startOfDay();
        $todayDay = $today->startOfDay();

        if ($charge->invoice_sent_at !== null) {
            $invoiceSentDay = CarbonImmutable::parse($charge->invoice_sent_at)
                ->timezone($workspace->timezone)
                ->startOfDay();

            if ($invoiceSentDay->equalTo($todayDay)) {
                return null;
            }
        }

        $daysFromDue = (int) $dueDay->diffInDays($todayDay, false);

        $isOneTimeKind = in_array($charge->kind, [Charge::KIND_FULL, Charge::KIND_DEPOSIT, Charge::KIND_BALANCE], true);

        $match = match ($daysFromDue) {
            -3 => $isOneTimeKind ? null : ['type' => 'client_due_soon', 'stage' => 'd-3'],
            0 => ['type' => 'client_due_today', 'stage' => 'd0'],
            3 => ['type' => 'client_overdue', 'stage' => 'o3'],
            10 => ['type' => 'client_overdue', 'stage' => 'o10'],
            default => null,
        };

        if ($match === null) {
            return null;
        }

        if ($match['type'] === 'client_overdue' && $sentOverdueCount >= 2) {
            return null;
        }

        return [
            'type' => $match['type'],
            'stage' => $match['stage'],
            'dedupe_key' => "{$match['type']}:{$charge->id}:{$match['stage']}",
            'charge' => $charge,
        ];
    }

    public function isEligible(Charge $charge): bool
    {
        $purchase = $charge->purchase;
        $workspace = $charge->workspace;

        if (! $purchase instanceof Purchase || ! $workspace instanceof Workspace) {
            return false;
        }

        $client = $purchase->client;
        if (! $client instanceof Client) {
            return false;
        }

        if ($charge->paid_at !== null || $charge->voided_at !== null || $charge->due_date === null) {
            return false;
        }

        if ($purchase->status !== 'active') {
            return false;
        }

        if (! $workspace->client_reminders_enabled || ! $purchase->client_reminders_enabled || ! $client->reminders_enabled) {
            return false;
        }

        if ($client->archived_at !== null || $client->email_bounced_at !== null) {
            return false;
        }

        if ($client->email === null || filter_var($client->email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $dueDay = CarbonImmutable::parse($charge->due_date, $workspace->timezone)->startOfDay();
        $isDeliveryDriven = in_array($charge->kind, [Charge::KIND_FULL, Charge::KIND_BALANCE], true);

        // R4: backdated charges created after their due date never trigger client reminders
        // (does not apply to delivery-driven full/balance charges whose due date is set on delivery).
        if (! $isDeliveryDriven && $charge->created_at !== null) {
            $createdDay = CarbonImmutable::parse($charge->created_at)->timezone($workspace->timezone)->startOfDay();
            if ($dueDay->lt($createdDay)) {
                return false;
            }
        }

        // R4: enabling client reminders only affects charges due on or after the day enabled.
        if ($workspace->client_reminders_enabled_at !== null) {
            $enabledDay = CarbonImmutable::parse($workspace->client_reminders_enabled_at)->timezone($workspace->timezone)->startOfDay();
            if ($dueDay->lt($enabledDay)) {
                return false;
            }
        }

        return true;
    }
}
