<?php

namespace App\Actions;

use App\Models\Activity;
use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DeleteAccount
{
    public function handle(User $user): void
    {
        $workspaces = $user->workspaces()->get();

        DB::transaction(function () use ($user, $workspaces): void {
            foreach ($workspaces as $workspace) {
                $this->deleteWorkspaceData($workspace);
            }

            DB::table('workspace_user')->where('user_id', $user->id)->delete();
            $user->delete();
        });

        foreach ($workspaces as $workspace) {
            Storage::disk('local')->deleteDirectory("exports/{$workspace->id}");
            Storage::disk('public')->deleteDirectory("logos/{$workspace->id}");
        }
    }

    private function deleteWorkspaceData(Workspace $workspace): void
    {
        EmailLog::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->delete();
        Activity::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->delete();
        Charge::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->delete();
        Purchase::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->delete();
        CatalogItem::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->delete();
        Client::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->delete();
        DB::table('workspace_user')->where('workspace_id', $workspace->id)->delete();
        $workspace->delete();
    }
}
