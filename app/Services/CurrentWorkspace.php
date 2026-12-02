<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Auth;

class CurrentWorkspace
{
    private ?Workspace $cached = null;

    private bool $resolved = false;

    private ?string $resolvedUserId = null;

    public function get(): ?Workspace
    {
        $user = Auth::user();
        $userId = $user instanceof User ? $user->id : null;

        if ($this->resolved && $this->resolvedUserId === $userId) {
            return $this->cached;
        }

        if (! $user instanceof User) {
            $this->cached = null;
            $this->resolved = true;
            $this->resolvedUserId = null;

            return null;
        }

        $this->cached = $user->workspaces()->first();
        $this->resolved = true;
        $this->resolvedUserId = $user->id;

        return $this->cached;
    }

    public function id(): ?string
    {
        return $this->get()?->id;
    }

    public function set(?Workspace $workspace): void
    {
        $this->cached = $workspace;
        $this->resolved = true;
        $user = Auth::user();
        $this->resolvedUserId = $user instanceof User ? $user->id : null;
    }

    public function clear(): void
    {
        $this->cached = null;
        $this->resolved = false;
        $this->resolvedUserId = null;
    }
}
