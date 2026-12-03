<?php

namespace App\Actions;

use App\Models\Activity;
use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Feedback;
use App\Models\FeedbackAttachment;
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
        $feedbackAttachments = FeedbackAttachment::query()
            ->whereIn('feedback_id', Feedback::withoutGlobalScope('workspace')
                ->whereIn('workspace_id', $workspaces->pluck('id'))
                ->select('id'))
            ->get(['disk', 'path']);

        DB::transaction(function () use ($user, $workspaces): void {
            foreach ($workspaces as $workspace) {
                $this->deleteWorkspaceData($workspace);
            }

            $user->socialAccounts()->delete();
            DB::table('workspace_user')->where('user_id', $user->id)->delete();
            $user->delete();
        });

        $exportDisk = (string) config('hub.export_disk', 'local');
        $logoDisk = (string) config('hub.logo_disk', 'public');
        $feedbackDisk = (string) config('hub.feedback_disk', 'local');

        foreach ($feedbackAttachments as $attachment) {
            Storage::disk($attachment->disk)->delete($attachment->path);
        }

        foreach ($workspaces as $workspace) {
            Storage::disk($exportDisk)->deleteDirectory("exports/{$workspace->id}");
            Storage::disk($logoDisk)->deleteDirectory("logos/{$workspace->id}");
            Storage::disk($feedbackDisk)->deleteDirectory("feedback/{$workspace->id}");
        }
    }

    private function deleteWorkspaceData(Workspace $workspace): void
    {
        $feedbackIds = Feedback::withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->pluck('id');
        if ($feedbackIds->isNotEmpty()) {
            FeedbackAttachment::query()->whereIn('feedback_id', $feedbackIds)->delete();
            Feedback::withoutGlobalScope('workspace')->whereIn('id', $feedbackIds)->delete();
        }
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
