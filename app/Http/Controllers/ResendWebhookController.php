<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\EmailLog;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ResendWebhookController
{
    private const MAX_TIMESTAMP_DRIFT_SECONDS = 300;

    public function __invoke(Request $request, ActivityLogger $activities): Response
    {
        $secret = (string) config('services.resend.webhook_secret', '');

        if ($secret === '') {
            abort(404);
        }

        $secretBytes = $this->decodeWebhookSecret($secret);
        if ($secretBytes === null) {
            abort(404);
        }

        $rawBody = $request->getContent();
        $svixId = (string) $request->header('svix-id', '');
        $svixTimestamp = (string) $request->header('svix-timestamp', '');
        $svixSignature = (string) $request->header('svix-signature', '');

        if (! $this->hasValidSignature($rawBody, $svixId, $svixTimestamp, $svixSignature, $secretBytes)) {
            return response('Unauthorized', 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->noContent(200);
        }

        $eventType = (string) ($payload['type'] ?? '');
        $bounceType = strtolower((string) data_get($payload, 'data.bounce.type', ''));

        $targetStatus = match (true) {
            $eventType === 'email.bounced' && $bounceType === 'permanent' => 'bounced',
            $eventType === 'email.complained' => 'complained',
            default => null,
        };

        if ($targetStatus === null) {
            return response()->noContent(200);
        }

        $providerMessageId = data_get($payload, 'data.email_id');
        if (! is_string($providerMessageId) || $providerMessageId === '') {
            return response()->noContent(200);
        }

        $description = (string) (data_get($payload, 'data.bounce.message') ?: $eventType);

        DB::transaction(function () use ($providerMessageId, $targetStatus, $description, $activities): void {
            $log = EmailLog::withoutGlobalScope('workspace')
                ->with('workspace')
                ->where('provider_message_id', $providerMessageId)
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

    private function decodeWebhookSecret(string $secret): ?string
    {
        $raw = str_starts_with($secret, 'whsec_')
            ? substr($secret, 6)
            : $secret;

        $decoded = base64_decode($raw, true);

        return is_string($decoded) && $decoded !== '' ? $decoded : null;
    }

    private function hasValidSignature(
        string $rawBody,
        string $svixId,
        string $svixTimestamp,
        string $svixSignature,
        string $secretBytes,
    ): bool {
        if ($svixId === '' || $svixTimestamp === '' || $svixSignature === '' || ! ctype_digit($svixTimestamp)) {
            return false;
        }

        if (abs(time() - (int) $svixTimestamp) > self::MAX_TIMESTAMP_DRIFT_SECONDS) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', "{$svixId}.{$svixTimestamp}.{$rawBody}", $secretBytes, true));
        $signatures = preg_split('/\s+/', trim($svixSignature)) ?: [];

        foreach ($signatures as $entry) {
            if (! str_starts_with($entry, 'v1,')) {
                continue;
            }

            $candidate = substr($entry, 3);
            if ($candidate !== '' && hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }
}
