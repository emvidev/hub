<?php

namespace App\Jobs;

use App\Actions\ExportWorkspaceData;
use App\Mail\WorkspaceExportReadyMail;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class ExportWorkspaceDataJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceId,
        public readonly string $userId,
    ) {}

    public function handle(ExportWorkspaceData $exporter, CurrentWorkspace $currentWorkspace): void
    {
        $workspace = Workspace::query()->find($this->workspaceId);
        $user = User::query()->find($this->userId);

        if ($workspace === null || $user === null) {
            return;
        }

        $currentWorkspace->set($workspace);

        try {
            $relativePath = $exporter->handle($workspace);

            $downloadUrl = URL::temporarySignedRoute(
                'exports.download',
                now()->addHours(24),
                [
                    'workspace' => $workspace->id,
                    'file' => basename($relativePath),
                ],
            );

            Mail::to($user->email)->send(new WorkspaceExportReadyMail($workspace, $downloadUrl));
        } finally {
            $currentWorkspace->clear();
        }
    }
}
