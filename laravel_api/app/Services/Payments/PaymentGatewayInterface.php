<?php

namespace App\Services\Payments;

use App\Models\Payment;

interface PaymentGatewayInterface
{
    public function initiatePayment(Payment $payment, array $payload = []): array;

    public function queryPayment(Payment $payment): array;

    public function verifyCallback(array $payload): bool;

    public function refund(Payment $payment, int $amount, array $payload = []): array;
}
