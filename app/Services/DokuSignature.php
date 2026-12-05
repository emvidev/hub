<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Throwable;

class DokuSignature
{
    public const int MAX_TIMESTAMP_DRIFT_SECONDS = 600;

    public static function digest(string $body): string
    {
        return base64_encode(hash('sha256', $body, true));
    }

    public static function componentString(
        string $clientId,
        string $requestId,
        string $requestTimestamp,
        string $requestTarget,
        ?string $body = null,
    ): string {
        $lines = [
            "Client-Id:{$clientId}",
            "Request-Id:{$requestId}",
            "Request-Timestamp:{$requestTimestamp}",
            "Request-Target:{$requestTarget}",
        ];

        if ($body !== null && $body !== '') {
            $lines[] = 'Digest:'.self::digest($body);
        }

        return implode("\n", $lines);
    }

    public static function sign(
        string $secretKey,
        string $clientId,
        string $requestId,
        string $requestTimestamp,
        string $requestTarget,
        ?string $body = null,
    ): string {
        $component = self::componentString(
            clientId: $clientId,
            requestId: $requestId,
            requestTimestamp: $requestTimestamp,
            requestTarget: $requestTarget,
            body: $body,
        );

        return 'HMACSHA256='.base64_encode(hash_hmac('sha256', $component, $secretKey, true));
    }

    public static function verifyWebhook(Request $request, string $requestTarget = '/webhooks/doku'): bool
    {
        $expectedClientId = (string) config('services.doku.client_id', '');
        $secretKey = (string) config('services.doku.secret_key', '');

        if ($expectedClientId === '' || $secretKey === '') {
            return false;
        }

        $clientId = $request->header('Client-Id');
        $requestId = $request->header('Request-Id');
        $requestTimestamp = $request->header('Request-Timestamp');
        $signature = $request->header('Signature');

        if (! is_string($clientId) || ! is_string($requestId) || ! is_string($requestTimestamp) || ! is_string($signature)) {
            return false;
        }

        if ($clientId === '' || $requestId === '' || $requestTimestamp === '' || $signature === '') {
            return false;
        }

        if (! hash_equals($expectedClientId, $clientId)) {
            return false;
        }

        try {
            $parsedTimestamp = CarbonImmutable::parse($requestTimestamp, 'UTC');
        } catch (Throwable) {
            return false;
        }

        if (CarbonImmutable::now('UTC')->diffInSeconds($parsedTimestamp, absolute: true) > self::MAX_TIMESTAMP_DRIFT_SECONDS) {
            return false;
        }

        $expectedSignature = self::sign(
            secretKey: $secretKey,
            clientId: $clientId,
            requestId: $requestId,
            requestTimestamp: $requestTimestamp,
            requestTarget: $requestTarget,
            body: $request->getContent(),
        );

        return hash_equals($expectedSignature, $signature);
    }
}
