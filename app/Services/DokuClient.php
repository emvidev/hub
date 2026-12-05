<?php

namespace App\Services;

use App\Models\PlanPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class DokuClient
{
    public function isConfigured(): bool
    {
        $clientId = config('services.doku.client_id');
        $secretKey = config('services.doku.secret_key');

        return is_string($clientId) && $clientId !== ''
            && is_string($secretKey) && $secretKey !== '';
    }

    /**
     * @return array{payment_url: string, expires_at: CarbonImmutable}
     */
    public function createCheckoutPayment(PlanPayment $payment, User $user): array
    {
        $clientId = (string) config('services.doku.client_id', '');
        $secretKey = (string) config('services.doku.secret_key', '');
        $baseUrl = rtrim((string) config('services.doku.base_url', 'https://api-sandbox.doku.com'), '/');

        if ($clientId === '' || $secretKey === '') {
            throw new RuntimeException('DOKU is not configured.');
        }

        $requestId = (string) Str::uuid();
        $requestTimestamp = CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z');
        $requestTarget = '/checkout/v1/payment';

        $payload = [
            'order' => [
                'amount' => $payment->amount_idr,
                'invoice_number' => $payment->order_number,
                'callback_url' => route('settings.plan', ['payment' => $payment->id]),
                'auto_redirect' => true,
            ],
            'payment' => [
                'payment_due_date' => 60,
            ],
            'customer' => [
                'id' => (string) $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ];

        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $signature = DokuSignature::sign(
            secretKey: $secretKey,
            clientId: $clientId,
            requestId: $requestId,
            requestTimestamp: $requestTimestamp,
            requestTarget: $requestTarget,
            body: $rawBody,
        );

        $response = Http::timeout(15)
            ->withHeaders([
                'Client-Id' => $clientId,
                'Request-Id' => $requestId,
                'Request-Timestamp' => $requestTimestamp,
                'Signature' => $signature,
                'Accept' => 'application/json',
            ])
            ->withBody($rawBody, 'application/json')
            ->post("{$baseUrl}{$requestTarget}");

        if (! $response->successful()) {
            throw new RuntimeException("DOKU checkout request failed with status {$response->status()}.");
        }

        $data = $response->json();
        $paymentUrl = is_array($data) ? data_get($data, 'response.payment.url') : null;

        if (! is_string($paymentUrl) || $paymentUrl === '') {
            throw new RuntimeException('DOKU checkout response missing payment.url.');
        }

        $expiredRaw = data_get($data, 'response.payment.expired_datetime');
        $expiresAt = is_string($expiredRaw) && $expiredRaw !== ''
            ? CarbonImmutable::parse($expiredRaw)
            : CarbonImmutable::now()->addMinutes(60);

        return [
            'payment_url' => $paymentUrl,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * @return array{status: string, amount_idr: ?int, payment_channel: ?string}
     */
    public function checkOrderStatus(string $orderNumber): array
    {
        $clientId = (string) config('services.doku.client_id', '');
        $secretKey = (string) config('services.doku.secret_key', '');
        $baseUrl = rtrim((string) config('services.doku.base_url', 'https://api-sandbox.doku.com'), '/');

        if ($clientId === '' || $secretKey === '') {
            throw new RuntimeException('DOKU is not configured.');
        }

        $requestId = (string) Str::uuid();
        $requestTimestamp = CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z');
        $requestTarget = "/orders/v1/status/{$orderNumber}";

        $signature = DokuSignature::sign(
            secretKey: $secretKey,
            clientId: $clientId,
            requestId: $requestId,
            requestTimestamp: $requestTimestamp,
            requestTarget: $requestTarget,
        );

        $response = Http::timeout(15)
            ->withHeaders([
                'Client-Id' => $clientId,
                'Request-Id' => $requestId,
                'Request-Timestamp' => $requestTimestamp,
                'Signature' => $signature,
                'Accept' => 'application/json',
            ])
            ->get("{$baseUrl}{$requestTarget}");

        if (! $response->successful()) {
            throw new RuntimeException("DOKU status check failed with status {$response->status()}.");
        }

        $data = $response->json();
        $status = strtoupper((string) data_get($data, 'transaction.status', ''));
        $rawAmount = data_get($data, 'order.amount');
        $channel = data_get($data, 'channel.id') ?? data_get($data, 'service.id');

        return [
            'status' => $status,
            'amount_idr' => is_numeric($rawAmount) ? (int) $rawAmount : null,
            'payment_channel' => is_string($channel) && $channel !== '' ? $channel : null,
        ];
    }
}
