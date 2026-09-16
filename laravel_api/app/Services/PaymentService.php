<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Services\Payments\ClickPesaPaymentGateway;
use App\Services\Payments\MockPaymentGateway;
use App\Services\Payments\PaymentGatewayInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class PaymentService
{
    public function __construct(
        private readonly AppSettingsService $settings,
        private readonly ClickPesaPaymentService $clickPesa,
    ) {}

    public function gateway(string $provider): PaymentGatewayInterface
    {
        return match (strtolower($provider)) {
            'mock', 'manual' => new MockPaymentGateway,
            'clickpesa' => new ClickPesaPaymentGateway($this->clickPesa),
            default => throw new RuntimeException("Payment provider [{$provider}] is not configured."),
        };
    }

    public function initiate(array $attributes, array $payload = []): Payment
    {
        return DB::transaction(function () use ($attributes, $payload): Payment {
            $provider = strtolower((string) ($attributes['provider'] ?? 'mock'));
            $payment = Payment::create([
                'user_id' => $attributes['user_id'] ?? null,
                'fundi_id' => $attributes['fundi_id'] ?? null,
                'reference' => $attributes['reference'] ?? $this->newReference(),
                'provider' => $provider,
                'purpose' => $attributes['purpose'],
                'payable_type' => $attributes['payable_type'] ?? null,
                'payable_id' => $attributes['payable_id'] ?? null,
                'amount' => (int) $attributes['amount'],
                'currency' => $attributes['currency'] ?? $this->settings->platformCurrency(),
                'status' => 'PENDING',
            ]);

            $response = $this->gateway($provider)->initiatePayment($payment, $payload);
            $payment->update([
                'status' => strtoupper((string) ($response['status'] ?? 'PROCESSING')),
                'provider_transaction_id' => $response['providerTransactionId'] ?? $payment->provider_transaction_id,
                'provider_response' => $response,
            ]);

            return $payment->fresh();
        });
    }

    public function refresh(Payment $payment): Payment
    {
        $response = $this->gateway($payment->provider)->queryPayment($payment);
        $status = strtoupper((string) ($response['status'] ?? $payment->status));
        $payment->update([
            'status' => $status,
            'provider_transaction_id' => $response['providerTransactionId'] ?? $payment->provider_transaction_id,
            'provider_response' => $response,
            'paid_at' => $status === 'PAID' ? ($payment->paid_at ?? now()) : $payment->paid_at,
        ]);

        $payment = $payment->fresh();
        $this->applyMarketplacePaymentEffects($payment);

        return $payment;
    }

    public function applyCallback(array $payload): Payment
    {
        return DB::transaction(function () use ($payload): Payment {
            $provider = strtolower((string) ($payload['provider'] ?? 'mock'));
            if (! $this->gateway($provider)->verifyCallback($payload)) {
                throw new RuntimeException('Payment callback verification failed.');
            }

            $reference = (string) ($payload['reference'] ?? '');
            $providerTransactionId = (string) ($payload['providerTransactionId'] ?? $payload['provider_transaction_id'] ?? '');

            if ($reference === '' && $providerTransactionId === '') {
                throw new RuntimeException('Payment reference is required.');
            }

            $payment = Payment::query()
                ->when($reference !== '', fn ($query) => $query->where('reference', $reference))
                ->when($reference === '' && $providerTransactionId !== '', fn ($query) => $query->where('provider_transaction_id', $providerTransactionId))
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                throw new RuntimeException('Payment not found.');
            }

            $providerEventId = (string) ($payload['eventId'] ?? $payload['provider_event_id'] ?? $providerTransactionId ?: $reference);
            $existingEvent = DB::table('payment_events')
                ->where('provider_event_id', $providerEventId)
                ->lockForUpdate()
                ->first();

            if ($existingEvent) {
                $payment = $payment->fresh();
                $this->applyMarketplacePaymentEffects($payment);

                return $payment;
            }

            $status = strtoupper((string) ($payload['status'] ?? 'PROCESSING'));
            $paid = in_array($status, ['PAID', 'SUCCESS', 'SETTLED', 'COMPLETED'], true);
            $normalizedStatus = $paid ? 'PAID' : (in_array($status, ['FAILED', 'CANCELLED', 'REFUNDED'], true) ? $status : 'PROCESSING');

            DB::table('payment_events')->insert([
                'payment_id' => $payment->id,
                'provider' => $provider,
                'provider_event_id' => $providerEventId,
                'provider_transaction_id' => $providerTransactionId !== '' ? $providerTransactionId : null,
                'status' => $normalizedStatus,
                'payload' => json_encode($payload),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($payment->status === 'PAID') {
                $payment = $payment->fresh();
                $this->applyMarketplacePaymentEffects($payment);

                return $payment;
            }

            $payment->update([
                'status' => $normalizedStatus,
                'provider_transaction_id' => $providerTransactionId !== '' ? $providerTransactionId : $payment->provider_transaction_id,
                'provider_response' => $payload,
                'paid_at' => $normalizedStatus === 'PAID' ? now() : $payment->paid_at,
            ]);

            $payment = $payment->fresh();
            $this->applyMarketplacePaymentEffects($payment);

            return $payment;
        });
    }

    private function newReference(): string
    {
        return 'PAY-'.now()->format('YmdHis').'-'.Str::upper(Str::random(8));
    }

    private function applyMarketplacePaymentEffects(Payment $payment): void
    {
        if ($payment->purpose !== 'SERVICE_PAYMENT' || $payment->status !== 'PAID' || ! $payment->payable_id) {
            return;
        }

        if (! Schema::hasTable('service_requests') || ! Schema::hasColumn('service_requests', 'payment_status')) {
            return;
        }

        $payableType = str_replace('\\', '/', strtolower((string) $payment->payable_type));
        $serviceRequestTypes = [
            'service_request',
            'service_requests',
            str_replace('\\', '/', strtolower(ServiceRequest::class)),
        ];

        if (! in_array($payableType, $serviceRequestTypes, true)) {
            return;
        }

        ServiceRequest::query()
            ->whereKey($payment->payable_id)
            ->lockForUpdate()
            ->update([
                'payment_id' => $payment->id,
                'payment_status' => 'PAID',
                'paid_at' => $payment->paid_at ?? now(),
                'updated_at' => now(),
            ]);
    }
}
