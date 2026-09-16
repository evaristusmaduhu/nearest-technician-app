<?php

namespace App\Services\Payments;

use App\Models\Payment;

class MockPaymentGateway implements PaymentGatewayInterface
{
    public function initiatePayment(Payment $payment, array $payload = []): array
    {
        return [
            'provider' => 'mock',
            'reference' => $payment->reference,
            'status' => 'PROCESSING',
            'message' => 'Mock payment initiated. Use the callback endpoint to mark it paid in tests.',
        ];
    }

    public function queryPayment(Payment $payment): array
    {
        return [
            'provider' => 'mock',
            'reference' => $payment->reference,
            'status' => $payment->status,
        ];
    }

    public function verifyCallback(array $payload): bool
    {
        return (string) ($payload['provider'] ?? 'mock') === 'mock';
    }

    public function refund(Payment $payment, int $amount, array $payload = []): array
    {
        return [
            'provider' => 'mock',
            'reference' => $payment->reference,
            'status' => 'REFUNDED',
            'amount' => $amount,
        ];
    }
}
