<?php

namespace App\Http\Controllers;

use App\Actions\ActivateProFromPayment;
use App\Mail\ProPaymentMismatchMail;
use App\Models\PlanPayment;
use App\Services\DokuSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class DokuWebhookController extends Controller
{
    public function __invoke(Request $request, ActivateProFromPayment $activatePro): JsonResponse
    {
        if (! DokuSignature::verifyWebhook($request, '/webhooks/doku')) {
            Log::warning('DOKU webhook signature verification failed.', [
                'client_id' => $request->header('Client-Id'),
                'request_id' => $request->header('Request-Id'),
                'timestamp' => $request->header('Request-Timestamp'),
            ]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $payload = $request->json()->all();
        $orderNumber = data_get($payload, 'order.invoice_number');

        if (! is_string($orderNumber) || $orderNumber === '') {
            Log::warning('DOKU webhook missing order.invoice_number.');

            return response()->json(['status' => 'ignored'], 200);
        }

        $payment = PlanPayment::query()->where('order_number', $orderNumber)->first();

        if (! $payment instanceof PlanPayment) {
            Log::warning('DOKU webhook for unknown order.', [
                'order_number' => $orderNumber,
            ]);

            return response()->json(['status' => 'ignored'], 200);
        }

        $receivedAmount = data_get($payload, 'order.amount');
        if (! is_numeric($receivedAmount) || (int) $receivedAmount !== $payment->amount_idr) {
            $amountInt = is_numeric($receivedAmount) ? (int) $receivedAmount : 0;

            Log::error('DOKU webhook amount mismatch.', [
                'order_number' => $payment->order_number,
                'expected_amount_idr' => $payment->amount_idr,
                'received_amount_idr' => $receivedAmount,
            ]);

            $adminEmail = config('hub.admin_email');
            if (is_string($adminEmail) && $adminEmail !== '') {
                Mail::to($adminEmail)->send(new ProPaymentMismatchMail($payment, $amountInt));
            }

            return response()->json(['status' => 'mismatch'], 200);
        }

        $status = strtoupper((string) data_get($payload, 'transaction.status', ''));

        if ($status === 'SUCCESS') {
            $channel = data_get($payload, 'channel.id') ?? data_get($payload, 'service.id');
            $activatePro->handle($payment, is_string($channel) ? $channel : null);
        } elseif ($status === 'FAILED' && $payment->status === PlanPayment::STATUS_PENDING) {
            $payment->update(['status' => PlanPayment::STATUS_FAILED]);
        }

        return response()->json(['status' => 'ok'], 200);
    }
}
