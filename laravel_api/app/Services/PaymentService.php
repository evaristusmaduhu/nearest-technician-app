<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Services\Payments\ClickPesaPaymentGateway;
use App\Services\Payments\CentralBillingPaymentGateway;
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
            'central_billing', 'central-billing' => new CentralBillingPaymentGateway,
            default => throw new RuntimeException("Payment provider [{$provider}] is not configured."),
        };
    }

    public function initiate(array $attributes, array $payload = []): Payment
    {
        if (in_array(strtolower((string) ($attributes['provider'] ?? 'mock')), ['central_billing', 'central-billing'], true)) {
            return $this->initiateCentralBilling($attributes, $payload);
        }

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

    private function initiateCentralBilling(array $attributes, array $payload): Payment
    {
        $idempotencyKey = trim((string) ($attributes['idempotency_key'] ?? $payload['idempotencyKey'] ?? $payload['idempotency_key'] ?? ''));
        if (! preg_match('/^[A-Za-z0-9_-]{8,120}$/', $idempotencyKey)) {
            throw new RuntimeException('A valid payment idempotency key is required.');
        }

        $provider = 'central_billing';
        $fingerprintData = [
            'user' => $attributes['user_id'] ?? null,
            'fundi' => $attributes['fundi_id'] ?? null,
            'purpose' => $attributes['purpose'] ?? null,
            'payableType' => $attributes['payable_type'] ?? null,
            'payableId' => $attributes['payable_id'] ?? null,
            'amount' => (int) ($attributes['amount'] ?? 0),
            'currency' => strtoupper((string) ($attributes['currency'] ?? $this->settings->platformCurrency())),
            'method' => strtoupper((string) ($payload['paymentMethod'] ?? '')),
            'network' => strtoupper((string) ($payload['network'] ?? '')),
            'phone' => (string) ($payload['phoneNumber'] ?? $payload['phone_number'] ?? ''),
            'email' => strtolower(trim((string) ($payload['customerEmail'] ?? ''))),
        ];
        $fingerprint = hash('sha256', json_encode($fingerprintData, JSON_THROW_ON_ERROR));

        $payment = Payment::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($payment && ! hash_equals((string) $payment->request_fingerprint, $fingerprint)) {
            throw new RuntimeException('This idempotency key was already used for a different payment request.');
        }

        if (! $payment) {
            $openPayment = Payment::query()
                ->where('provider', $provider)
                ->where('user_id', $attributes['user_id'] ?? null)
                ->where('purpose', $attributes['purpose'])
                ->where('payable_type', $attributes['payable_type'] ?? null)
                ->where('payable_id', $attributes['payable_id'] ?? null)
                ->whereIn('status', ['PENDING', 'PROCESSING', 'UNKNOWN'])
                ->latest('id')
                ->first();

            if ($openPayment) {
                if (! is_string($openPayment->request_fingerprint)
                    || ! hash_equals($openPayment->request_fingerprint, $fingerprint)) {
                    throw new RuntimeException('An unresolved payment already exists for this service request. Complete or reconcile it before changing payment details.');
                }
                $payment = $openPayment;
            }
        }

        if (! $payment) {
            try {
                $payment = DB::transaction(fn (): Payment => Payment::create([
                    'user_id' => $attributes['user_id'] ?? null,
                    'fundi_id' => $attributes['fundi_id'] ?? null,
                    'reference' => $attributes['reference'] ?? $this->newReference(),
                    'provider' => $provider,
                    'purpose' => $attributes['purpose'],
                    'payable_type' => $attributes['payable_type'] ?? null,
                    'payable_id' => $attributes['payable_id'] ?? null,
                    'amount' => (int) $attributes['amount'],
                    'currency' => strtoupper((string) ($attributes['currency'] ?? $this->settings->platformCurrency())),
                    'status' => 'PENDING',
                    'idempotency_key' => $idempotencyKey,
                    'request_fingerprint' => $fingerprint,
                ]));
            } catch (\Illuminate\Database\QueryException $exception) {
                $payment = Payment::query()->where('idempotency_key', $idempotencyKey)->first();
                if (! $payment) {
                    throw $exception;
                }
                if (! hash_equals((string) $payment->request_fingerprint, $fingerprint)) {
                    throw new RuntimeException('This idempotency key was already used for a different payment request.');
                }
            }
        }

        if ($payment->provider_transaction_id) {
            return $payment->fresh();
        }

        try {
            $response = $this->gateway($provider)->initiatePayment($payment, $payload);
            $payment->update([
                'status' => strtoupper((string) ($response['status'] ?? 'PROCESSING')),
                'provider_transaction_id' => $response['providerTransactionId'] ?? null,
                'provider_response' => $response,
            ]);
        } catch (\Throwable $exception) {
            // Keep the local idempotency record. A retry reuses the same central idempotency key.
            $payment->update(['status' => 'UNKNOWN', 'provider_response' => ['initiationOutcome' => 'unknown']]);
            throw $exception;
        }

        return $payment->fresh();
    }

    public function applyCentralBillingEvent(array $payload): Payment
    {
        $expectedApp = (string) config('services.billing.application_id');
        if ($expectedApp === '' || ! hash_equals($expectedApp, (string) ($payload['applicationId'] ?? ''))) {
            throw new RuntimeException('Central billing event application does not match.');
        }

        $reference = trim((string) ($payload['externalReference'] ?? ''));
        $eventId = trim((string) ($payload['eventId'] ?? ''));
        if ($reference === '' || $eventId === '') {
            throw new RuntimeException('Central billing event is missing its reference.');
        }

        return DB::transaction(function () use ($payload, $reference, $eventId): Payment {
            $payment = Payment::query()
                ->where('reference', $reference)
                ->where('provider', 'central_billing')
                ->lockForUpdate()
                ->first();
            if (! $payment) {
                throw new RuntimeException('Central billing payment was not found.');
            }

            if (strtoupper((string) ($payload['currency'] ?? '')) !== strtoupper((string) $payment->currency)
                || $this->amountInMinorUnits($payload['amount'] ?? null) !== ((int) $payment->amount * 100)) {
                throw new RuntimeException('Central billing event amount or currency does not match the payment.');
            }
            $storedResponse = $payment->provider_response ?? [];
            $centralReference = (string) ($storedResponse['reference'] ?? '');
            $actualProvider = (string) ($storedResponse['actualProvider'] ?? '');
            if (($centralReference !== '' && ! hash_equals($centralReference, (string) ($payload['reference'] ?? '')))
                || ($actualProvider !== '' && ! hash_equals($actualProvider, (string) ($payload['provider'] ?? '')))) {
                throw new RuntimeException('Central billing event does not match the recorded checkout.');
            }

            $existing = DB::table('payment_events')->where('provider_event_id', $eventId)->first();
            if ($existing) {
                if ((int) $existing->payment_id !== (int) $payment->id) {
                    throw new RuntimeException('Central billing event identifier is already associated with another payment.');
                }
                return $payment->fresh();
            }

            $eventType = (string) ($payload['eventType'] ?? '');
            $status = match ($eventType) {
                'payment.succeeded' => 'PAID',
                'payment.failed' => 'FAILED',
                'payment.expired' => 'EXPIRED',
                'payment.refunded' => strtoupper((string) ($payload['status'] ?? '')) === 'PARTIALLY_REFUNDED' ? 'PARTIALLY_REFUNDED' : 'REFUNDED',
                default => null,
            };
            if ($status === null) {
                throw new RuntimeException('Central billing event type is not supported.');
            }

            DB::table('payment_events')->insert([
                'payment_id' => $payment->id,
                'provider' => 'central_billing',
                'provider_event_id' => $eventId,
                'provider_transaction_id' => $payload['reference'] ?? null,
                'status' => $status,
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $currentStatus = strtoupper((string) $payment->status);
            $refundStates = ['PARTIALLY_REFUNDED', 'REFUNDED'];
            $preserveCurrentState = (in_array($currentStatus, $refundStates, true) && ! in_array($status, $refundStates, true))
                || ($currentStatus === 'REFUNDED' && $status === 'PARTIALLY_REFUNDED')
                || ($currentStatus === 'PAID' && in_array($status, ['FAILED', 'EXPIRED'], true));
            if (! $preserveCurrentState) {
                $payment->update([
                    'status' => $status,
                    'provider_response' => $payload,
                    'paid_at' => $status === 'PAID' ? ($payment->paid_at ?? now()) : $payment->paid_at,
                ]);
            }

            $payment = $payment->fresh();
            $this->applyMarketplacePaymentEffects($payment);

            return $payment;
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

    private function amountInMinorUnits(mixed $amount): ?int
    {
        $value = trim((string) $amount);
        if (! preg_match('/^(\d{1,16})(?:\.(\d{1,2}))?$/', $value, $matches)) {
            return null;
        }

        return ((int) $matches[1] * 100) + (int) str_pad($matches[2] ?? '', 2, '0');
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
