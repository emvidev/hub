<?php

namespace App\Policies;

use App\Models\CatalogItem;
use App\Models\User;
use App\Services\CurrentWorkspace;

class CatalogItemPolicy
{
    public function viewAny(User $user): bool
    {
        return app(CurrentWorkspace::class)->id() !== null;
    }

    public function view(User $user, CatalogItem $catalogItem): bool
    {
        return $catalogItem->workspace_id === app(CurrentWorkspace::class)->id();
    }

    public function create(User $user): bool
    {
        return app(CurrentWorkspace::class)->id() !== null;
    }

    public function update(User $user, CatalogItem $catalogItem): bool
    {
        return $catalogItem->workspace_id === app(CurrentWorkspace::class)->id();
    }

    public function delete(User $user, CatalogItem $catalogItem): bool
    {
        return $catalogItem->workspace_id === app(CurrentWorkspace::class)->id();
    }
}
