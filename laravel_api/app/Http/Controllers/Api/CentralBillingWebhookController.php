<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class CentralBillingWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        $raw = $request->getContent();
        $time = trim((string) $request->header('X-Time', ''));
        $signature = trim((string) $request->header('X-Signature', ''));
        $secret = trim((string) config('services.billing.webhook_secret'));

        if ($secret === '' || ! preg_match('/^\d{10}$/', $time) || abs(now()->timestamp - (int) $time) > 300
            || strlen($raw) > 262144 || ! preg_match('/^[a-f0-9]{64}$/i', $signature)) {
            return response()->json(['success' => false, 'message' => 'Webhook signature rejected.'], 401);
        }

        $expected = hash_hmac('sha256', $time.'.'.$raw, $secret);
        if (! hash_equals($expected, strtolower($signature))) {
            return response()->json(['success' => false, 'message' => 'Webhook signature rejected.'], 401);
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            return response()->json(['success' => false, 'message' => 'Invalid webhook payload.'], 400);
        }

        try {
            $payments->applyCentralBillingEvent($payload);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => 'Webhook event could not be applied.'], 422);
        }

        return response()->json(['success' => true]);
    }
}
