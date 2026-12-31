<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CentralBillingPaymentGateway implements PaymentGatewayInterface
{
    public function initiatePayment(Payment $payment, array $payload = []): array
    {
        $method = strtoupper((string) ($payload['paymentMethod'] ?? ''));
        if (! in_array($method, ['CARD', 'MOBILE_MONEY'], true)) {
            throw new RuntimeException('Choose card or mobile money to continue.');
        }

        $email = trim((string) ($payload['customerEmail'] ?? ''));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('A valid customer email is required for checkout.');
        }

        $body = [
            'productCode' => (string) config('services.billing.service_product_code', 'SERVICE_PAYMENT'),
            'customerReference' => (string) ($payment->user_id ?? $payment->id),
            'customerEmail' => $email,
            'customerName' => trim((string) ($payload['customerName'] ?? 'Customer')),
            'externalReference' => $payment->reference,
            'paymentMethod' => $method,
            'provider' => 'AUTO',
            'amount' => number_format((int) $payment->amount, 2, '.', ''),
        ];

        if ($method === 'MOBILE_MONEY') {
            $network = strtoupper((string) ($payload['network'] ?? ''));
            if (! in_array($network, ['VODAFONE', 'AIRTEL', 'TIGO', 'HALOPESA'], true)) {
                throw new RuntimeException('Choose a supported mobile money operator.');
            }
            $phone = $this->tanzaniaPhone((string) ($payload['phoneNumber'] ?? ''));
            if ($phone === null) {
                throw new RuntimeException('Enter a valid Tanzania mobile number.');
            }
            $body['network'] = $network;
            $body['phoneNumber'] = $phone;
        }

        $session = $this->request('POST', '/api/v1/checkout/sessions', [
            'Idempotency-Key' => 'nearest_payment_'.$payment->id,
        ], $body);

        return $this->normalize($session);
    }

    public function queryPayment(Payment $payment): array
    {
        $sessionId = trim((string) $payment->provider_transaction_id);
        if ($sessionId === '') {
            return ['provider' => 'central_billing', 'reference' => $payment->reference, 'status' => 'UNKNOWN'];
        }

        return $this->normalize($this->request('GET', '/api/v1/checkout/sessions/'.rawurlencode($sessionId)));
    }

    public function verifyCallback(array $payload): bool
    {
        return false;
    }

    public function refund(Payment $payment, int $amount, array $payload = []): array
    {
        throw new RuntimeException('Refunds for this payment are managed by the central billing team.');
    }

    private function request(string $method, string $path, array $extraHeaders = [], ?array $body = null): array
    {
        $base = rtrim((string) config('services.billing.base_url'), '/');
        $apiKey = trim((string) config('services.billing.api_key'));
        if (! str_starts_with($base, 'https://') || $apiKey === '') {
            throw new RuntimeException('Central billing is not configured for this application.');
        }

        $request = Http::acceptJson()
            ->asJson()
            ->timeout(20)
            ->connectTimeout(5)
            ->withHeaders(['X-Api-Key' => $apiKey, ...$extraHeaders]);

        $response = $method === 'GET'
            ? $request->get($base.$path)
            : $request->post($base.$path, $body ?? []);

        return $response->throw()->json() ?? [];
    }

    private function normalize(array $session): array
    {
        $status = strtoupper((string) ($session['status'] ?? 'UNKNOWN'));
        $status = match ($status) {
            'SUCCEEDED' => 'PAID',
            'FAILED' => 'FAILED',
            'CANCELLED' => 'CANCELLED',
            'EXPIRED' => 'EXPIRED',
            'PARTIALLY_REFUNDED' => 'PARTIALLY_REFUNDED',
            'REFUNDED' => 'REFUNDED',
            'CREATED', 'PENDING' => 'PENDING',
            'PROCESSING' => 'PROCESSING',
            default => 'UNKNOWN',
        };

        return [
            'provider' => 'central_billing',
            'reference' => (string) ($session['reference'] ?? ''),
            'providerTransactionId' => isset($session['id']) ? (string) $session['id'] : null,
            'status' => $status,
            'checkoutUrl' => $session['checkoutUrl'] ?? null,
            'paymentMethod' => $session['paymentMethod'] ?? null,
            'network' => $session['network'] ?? null,
            'actualProvider' => $session['provider'] ?? null,
            'message' => $session['message'] ?? null,
        ];
    }

    private function tanzaniaPhone(string $phone): ?string
    {
        $phone = preg_replace('/[\s()+-]/', '', trim($phone)) ?? '';
        if (preg_match('/^0([67]\d{8})$/', $phone, $match)) {
            $phone = '255'.$match[1];
        }

        return preg_match('/^255[67]\d{8}$/', $phone) ? $phone : null;
    }
}
