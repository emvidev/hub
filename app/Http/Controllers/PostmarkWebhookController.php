<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\EmailLog;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PostmarkWebhookController
{
    public function __invoke(Request $request, ActivityLogger $activities): Response
    {
        $expectedUser = (string) config('services.postmark.webhook_username', '');
        $expectedPass = (string) config('services.postmark.webhook_password', '');

        if ($expectedUser === '' || $expectedPass === '') {
            abort(404);
        }

        $providedUser = (string) ($request->getUser() ?? '');
        $providedPass = (string) ($request->getPassword() ?? '');

        if (! hash_equals($expectedUser, $providedUser) || ! hash_equals($expectedPass, $providedPass)) {
            return response('Unauthorized', 401, ['WWW-Authenticate' => 'Basic realm="Postmark"']);
        }

        /** @var array<string, mixed> $payload */
        $payload = $request->json()->all();
        $recordType = (string) ($payload['RecordType'] ?? '');
        $bounceType = (string) ($payload['Type'] ?? '');

        $targetStatus = match (true) {
            $recordType === 'Bounce' && in_array($bounceType, ['HardBounce', 'BadEmailAddress', 'ManuallyDeactivated'], true) => 'bounced',
            $recordType === 'SpamComplaint' => 'complained',
            default => null,
        };

        if ($targetStatus === null) {
            return response()->noContent(200);
        }

        $emailLogId = data_get($payload, 'Metadata.email_log_id');
        if (! is_string($emailLogId) || $emailLogId === '') {
            return response()->noContent(200);
        }

        $description = (string) ($payload['Description'] ?? $payload['Details'] ?? $recordType);

        DB::transaction(function () use ($emailLogId, $targetStatus, $description, $activities): void {
            $log = EmailLog::withoutGlobalScope('workspace')
                ->with('workspace')
                ->whereKey($emailLogId)
                ->lockForUpdate()
                ->first();

            if ($log === null) {
                return;
            }

            if ($log->status === $targetStatus) {
                return;
            }

            $log->update([
                'status' => $targetStatus,
                'failure_reason' => Str::limit($description, 500),
            ]);

            if ($log->client_id !== null) {
                $client = Client::withoutGlobalScope('workspace')
                    ->whereKey($log->client_id)
                    ->lockForUpdate()
                    ->first();

                if ($client !== null
                    && $client->email_bounced_at === null
                    && strtolower((string) $log->recipient_email) === strtolower((string) $client->email)
                ) {
                    $client->update(['email_bounced_at' => now()]);

                    $activities->log(
                        workspace: $log->workspace,
                        subject: $client,
                        event: 'client.email_bounced',
                        actor: null,
                        properties: [
                            'email_log_id' => $log->id,
                            'reason' => $targetStatus,
                        ],
                    );
                }
            }
        });

        return response()->noContent(200);
    }
}
