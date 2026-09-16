<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Services\ClickPesaPaymentService;
use RuntimeException;

class ClickPesaPaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly ClickPesaPaymentService $clickPesa) {}

    public function initiatePayment(Payment $payment, array $payload = []): array
    {
        $phoneNumber = (string) ($payload['phoneNumber']
            ?? $payload['phone_number']
            ?? $payload['payerPhone']
            ?? $payload['payer_phone']
            ?? '');

        if ($phoneNumber === '') {
            throw new RuntimeException('A payer phone number is required for ClickPesa payments.');
        }

        $response = $this->clickPesa->initiateMarketplacePayment($payment, $phoneNumber);

        return [
            'provider' => 'clickpesa',
            'reference' => $payment->reference,
            'providerTransactionId' => $this->providerTransactionId($response),
            'status' => $this->normalizeStatus($this->latestPayload($response)['status'] ?? 'PROCESSING'),
            'message' => $this->latestPayload($response)['message'] ?? 'ClickPesa payment initiated.',
            'raw' => $response,
        ];
    }

    public function queryPayment(Payment $payment): array
    {
        $response = $this->clickPesa->queryMarketplacePayment($payment);
        $latest = $this->latestPayload($response);

        return [
            'provider' => 'clickpesa',
            'reference' => $payment->reference,
            'providerTransactionId' => $this->providerTransactionId($response),
            'status' => $this->normalizeStatus($latest['status'] ?? $payment->status),
            'message' => $latest['message'] ?? null,
            'raw' => $response,
        ];
    }

    public function verifyCallback(array $payload): bool
    {
        $reference = (string) ($payload['reference'] ?? $payload['orderReference'] ?? $payload['order_reference'] ?? '');
        if ($reference === '') {
            return false;
        }

        $response = $this->clickPesa->paymentStatus($reference);
        $remoteStatus = $this->normalizeStatus($this->latestPayload($response)['status'] ?? '');
        $payloadStatus = $this->normalizeStatus((string) ($payload['status'] ?? ''));

        return $remoteStatus !== '' && $remoteStatus === $payloadStatus;
    }

    public function refund(Payment $payment, int $amount, array $payload = []): array
    {
        throw new RuntimeException('ClickPesa refunds are not implemented for marketplace payments yet.');
    }

    private function latestPayload(array $response): array
    {
        if (array_is_list($response)) {
            $first = $response[0] ?? [];

            return is_array($first) ? $first : [];
        }

        return $response;
    }

    private function providerTransactionId(array $response): ?string
    {
        $latest = $this->latestPayload($response);
        $value = $latest['id']
            ?? $latest['paymentId']
            ?? $latest['payment_id']
            ?? $latest['transactionId']
            ?? $latest['transaction_id']
            ?? null;

        return $value === null ? null : (string) $value;
    }

    private function normalizeStatus(string $status): string
    {
        return match (strtoupper($status)) {
            'PAID', 'SUCCESS', 'SETTLED', 'COMPLETED' => 'PAID',
            'FAILED', 'FAILURE', 'ERROR' => 'FAILED',
            'CANCELLED', 'CANCELED' => 'CANCELLED',
            'REFUNDED' => 'REFUNDED',
            'PENDING' => 'PENDING',
            default => $status === '' ? '' : 'PROCESSING',
        };
    }
}
