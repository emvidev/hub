<?php

namespace App\Actions;

use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Support\Facades\DB;

class CreateWorkspace
{
    /**
     * @param  array{name: string, currency: string, timezone: string, contact_email?: string|null, country_code?: string|null}  $data
     */
    public function handle(User $user, array $data): Workspace
    {
        return DB::transaction(function () use ($user, $data): Workspace {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $existing = $lockedUser->workspaces()->first();

            if ($existing instanceof Workspace) {
                app(CurrentWorkspace::class)->set($existing);

                return $existing;
            }

            $workspace = Workspace::create([
                'name' => $data['name'],
                'currency' => $data['currency'],
                'timezone' => $data['timezone'],
                'contact_email' => $data['contact_email'] ?? $lockedUser->email,
                'country_code' => $data['country_code'] ?? null,
                'plan' => 'free',
            ]);

            $workspace->users()->attach($lockedUser->id, ['role' => 'owner']);
            app(CurrentWorkspace::class)->set($workspace);

            return $workspace;
        });
    }
}
