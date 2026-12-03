<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\Workspace;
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
        $limits = config("plans.{$workspace->plan}");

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
            default => throw new InvalidArgumentException("Unknown plan resource [{$resource}]."),
        };
    }
}
