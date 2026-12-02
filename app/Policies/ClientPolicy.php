<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;
use App\Services\CurrentWorkspace;

class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return app(CurrentWorkspace::class)->id() !== null;
    }

    public function view(User $user, Client $client): bool
    {
        return $client->workspace_id === app(CurrentWorkspace::class)->id();
    }

    public function create(User $user): bool
    {
        return app(CurrentWorkspace::class)->id() !== null;
    }

    public function update(User $user, Client $client): bool
    {
        return $client->workspace_id === app(CurrentWorkspace::class)->id();
    }

    public function delete(User $user, Client $client): bool
    {
        return $client->workspace_id === app(CurrentWorkspace::class)->id();
    }
}
