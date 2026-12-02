<?php

namespace App\Policies;

use App\Models\Purchase;
use App\Models\User;
use App\Services\CurrentWorkspace;

class PurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return app(CurrentWorkspace::class)->id() !== null;
    }

    public function view(User $user, Purchase $purchase): bool
    {
        return $purchase->workspace_id === app(CurrentWorkspace::class)->id();
    }

    public function create(User $user): bool
    {
        return app(CurrentWorkspace::class)->id() !== null;
    }

    public function update(User $user, Purchase $purchase): bool
    {
        return $purchase->workspace_id === app(CurrentWorkspace::class)->id();
    }

    public function delete(User $user, Purchase $purchase): bool
    {
        return $purchase->workspace_id === app(CurrentWorkspace::class)->id();
    }
}
