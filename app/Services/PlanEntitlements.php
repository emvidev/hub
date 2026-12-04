<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class PlanEntitlements
{
    public function canCreate(Workspace $workspace, string $resource): bool
    {
        $limit = $this->limit($workspace, $resource);

        if ($limit === null) {
            return true;
        }

        return $this->usage($workspace, $resource) < $limit;
    }

    public function limit(Workspace $workspace, string $resource): ?int
    {
        $limits = config("plans.{$workspace->effectivePlan()}");

        if (! is_array($limits) || ! array_key_exists($resource, $limits)) {
            return null;
        }

        $value = $limits[$resource];

        return is_int($value) ? $value : null;
    }

    public function usage(Workspace $workspace, string $resource): int
    {
        return match ($resource) {
            'clients' => Client::withoutGlobalScope('workspace')
                ->where('workspace_id', $workspace->id)
                ->whereNull('archived_at')
                ->count(),
            'catalog_items' => CatalogItem::withoutGlobalScope('workspace')
                ->where('workspace_id', $workspace->id)
                ->whereNull('archived_at')
                ->count(),
            'active_purchases' => Purchase::withoutGlobalScope('workspace')
                ->where('workspace_id', $workspace->id)
                ->where('status', 'active')
                ->count(),
            'hub_invoices_per_month' => $this->hubInvoicesUsedThisMonth($workspace),
            default => throw new InvalidArgumentException("Unknown plan resource [{$resource}]."),
        };
    }

    public function allowsStyle(Workspace $workspace, string $template): bool
    {
        $styles = config("plans.{$workspace->effectivePlan()}.invoice_styles", ['payment_first']);

        return is_array($styles) && in_array($template, $styles, true);
    }

    public function showsHubBranding(Workspace $workspace): bool
    {
        return (bool) config("plans.{$workspace->effectivePlan()}.hub_branding", true);
    }

    public function hubInvoicesUsedThisMonth(Workspace $workspace): int
    {
        $now = CarbonImmutable::now($workspace->timezone);

        return Invoice::withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->whereBetween('issued_on', [
                $now->startOfMonth()->toDateString(),
                $now->endOfMonth()->toDateString(),
            ])
            ->count();
    }

    public function canIssueHubInvoice(Workspace $workspace): bool
    {
        return $this->canCreate($workspace, 'hub_invoices_per_month');
    }
}
