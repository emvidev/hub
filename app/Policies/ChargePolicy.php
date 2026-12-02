<?php

namespace App\Policies;

use App\Models\Charge;
use App\Models\User;
use App\Services\CurrentWorkspace;

class ChargePolicy
{
    public function viewAny(User $user): bool
    {
        return app(CurrentWorkspace::class)->id() !== null;
    }

    public function view(User $user, Charge $charge): bool
    {
        return $charge->workspace_id === app(CurrentWorkspace::class)->id();
    }

    public function create(User $user): bool
    {
        return app(CurrentWorkspace::class)->id() !== null;
    }

    public function update(User $user, Charge $charge): bool
    {
        return $charge->workspace_id === app(CurrentWorkspace::class)->id();
    }

    public function delete(User $user, Charge $charge): bool
    {
        return $charge->workspace_id === app(CurrentWorkspace::class)->id();
    }
}
