<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceSubcategory;
use App\Models\Technician;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketplaceFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_nearby_matching_filters_by_service_radius_and_verification(): void
    {
        $fixture = $this->marketplaceFixture();

        $response = $this->getJson('/api/fundis/nearby?serviceId='.$fixture['pipeLeak']->id.'&lat=-6.7247&lon=39.2198&radiusKm=10&customerId='.$fixture['customer']->id);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $ids = collect($response->json('data.fundis'))->pluck('id')->all();
        $this->assertContains($fixture['plumberA']->id, $ids);
        $this->assertContains($fixture['plumberB']->id, $ids);
        $this->assertNotContains($fixture['electrician']->id, $ids);
        $this->assertNotContains($fixture['pendingFundi']->id, $ids);
        $this->assertNotContains($fixture['farPlumber']->id, $ids);
    }

    public function test_service_request_creation_distributes_to_eligible_fundis(): void
    {
        $fixture = $this->marketplaceFixture();

        $response = $this->createPipeLeakRequest($fixture);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.request.status', 'OPEN');

        $requestId = $response->json('data.request.id');
        $this->assertDatabaseCount('service_request_candidates', 2);
        $this->assertDatabaseHas('service_request_candidates', [
            'service_request_id' => $requestId,
            'fundi_id' => $fixture['plumberA']->id,
            'status' => 'NOTIFIED',
        ]);
        $this->assertDatabaseHas('notifications', [
            'technician_id' => $fixture['plumberB']->id,
            'type' => 'service_request',
        ]);
    }

    public function test_mobile_can_list_customer_requests_and_fundi_leads(): void
    {
        $fixture = $this->marketplaceFixture();
        $requestId = $this->createPipeLeakRequest($fixture)->json('data.request.id');

        $this->getJson('/api/service-requests?customerId='.$fixture['customer']->id.'&activeOnly=true')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.requests.0.id', $requestId)
            ->assertJsonPath('data.requests.0.status', 'OPEN');

        $this->getJson('/api/fundis/'.$fixture['plumberA']->id.'/leads')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.leads.0.requestId', $requestId)
            ->assertJsonPath('data.leads.0.request.status', 'OPEN')
            ->assertJsonPath('data.leads.0.request.service.name', 'Pipe Leak Repair');
    }

    public function test_quote_acceptance_selects_one_fundi_and_rejects_competing_quotes(): void
    {
        $fixture = $this->marketplaceFixture();
        $requestId = $this->createPipeLeakRequest($fixture)->json('data.request.id');

        $quoteA = $this->submitQuote($requestId, $fixture['plumberA']->id, 30000)->json('data.quote.id');
        $quoteB = $this->submitQuote($requestId, $fixture['plumberB']->id, 25000)->json('data.quote.id');

        $this->postJson("/api/quotes/{$quoteB}/accept", [
            'customerId' => $fixture['customer']->id,
        ])->assertOk()
            ->assertJsonPath('data.request.status', 'CONFIRMED')
            ->assertJsonPath('data.request.assignedFundiId', $fixture['plumberB']->id);

        $this->assertDatabaseHas('quotes', ['id' => $quoteB, 'status' => 'ACCEPTED']);
        $this->assertDatabaseHas('quotes', ['id' => $quoteA, 'status' => 'REJECTED']);

        $this->postJson("/api/quotes/{$quoteA}/accept", [
            'customerId' => $fixture['customer']->id,
        ])->assertStatus(422);
    }

    public function test_job_lifecycle_completion_and_review_are_controlled(): void
    {
        $fixture = $this->marketplaceFixture();
        $requestId = $this->createPipeLeakRequest($fixture)->json('data.request.id');
        $quoteId = $this->submitQuote($requestId, $fixture['plumberB']->id, 25000)->json('data.quote.id');
        $this->postJson("/api/quotes/{$quoteId}/accept", ['customerId' => $fixture['customer']->id])->assertOk();

        foreach ([
            'FUNDI_ON_THE_WAY',
            'ARRIVED',
            'IN_PROGRESS',
            'AWAITING_COMPLETION_CONFIRMATION',
        ] as $status) {
            $this->patchJson("/api/jobs/{$requestId}/status", [
                'status' => $status,
                'actorRole' => 'fundi',
                'fundiId' => $fixture['plumberB']->id,
            ])->assertOk()
                ->assertJsonPath('data.request.status', $status);
        }

        $this->patchJson("/api/jobs/{$requestId}/status", [
            'status' => 'COMPLETED',
            'actorRole' => 'customer',
            'customerId' => $fixture['customer']->id,
        ])->assertOk()
            ->assertJsonPath('data.request.status', 'COMPLETED');

        $this->postJson('/api/reviews', [
            'serviceRequestId' => $requestId,
            'customerId' => $fixture['customer']->id,
            'rating' => 5,
            'comment' => 'Fast and professional.',
        ])->assertCreated()
            ->assertJsonPath('data.review.rating', 5);

        $this->postJson('/api/reviews', [
            'serviceRequestId' => $requestId,
            'customerId' => $fixture['customer']->id,
            'rating' => 4,
        ])->assertStatus(422);

        $fixture['plumberB']->refresh();
        $this->assertSame(1, $fixture['plumberB']->ratings_count);
        $this->assertSame(5.0, (float) $fixture['plumberB']->average_rating);
        $this->assertSame(1, $fixture['plumberB']->completed_jobs_count);
    }

    public function test_no_fundi_nearby_returns_clear_non_fake_result(): void
    {
        $fixture = $this->marketplaceFixture();

        $response = $this->postJson('/api/service-requests', [
            'customerId' => $fixture['customer']->id,
            'serviceId' => $fixture['pipeLeak']->id,
            'title' => 'Remote pipe leak',
            'description' => 'Need help far outside current service areas.',
            'lat' => -3.3869,
            'lon' => 36.6830,
            'address' => 'Arusha',
            'urgency' => 'NORMAL',
            'radiusKm' => 5,
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 'NO_FUNDI_AVAILABLE')
            ->assertJsonPath('data.request.status', 'SEARCHING');

        $this->assertDatabaseCount('service_request_candidates', 0);
    }

    public function test_payment_callback_is_idempotent(): void
    {
        $fixture = $this->marketplaceFixture();

        $payment = $this->postJson('/api/payments', [
            'userId' => $fixture['customer']->id,
            'provider' => 'mock',
            'purpose' => 'SERVICE_PAYMENT',
            'amount' => 25000,
            'currency' => 'TZS',
        ])->assertCreated()
            ->json('data.payment');

        $payload = [
            'provider' => 'mock',
            'reference' => $payment['reference'],
            'providerTransactionId' => 'MOCK-TXN-1',
            'eventId' => 'MOCK-EVENT-1',
            'status' => 'PAID',
        ];

        $this->postJson('/api/payments/callback', $payload)->assertOk()
            ->assertJsonPath('data.payment.status', 'PAID');
        $this->postJson('/api/payments/callback', $payload)->assertOk()
            ->assertJsonPath('data.payment.status', 'PAID');

        $this->assertDatabaseCount('payment_events', 1);
        $this->assertDatabaseHas('payments', [
            'reference' => $payment['reference'],
            'status' => 'PAID',
            'provider_transaction_id' => 'MOCK-TXN-1',
        ]);
    }

    public function test_mobile_config_exposes_backend_feature_flags_and_limits(): void
    {
        $response = $this->getJson('/api/mobile/config');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.config.currency', 'TZS')
            ->assertJsonPath('data.config.featureFlags.payments_enabled', true)
            ->assertJsonPath('data.config.featureFlags.scheduled_requests_enabled', true);
    }

    public function test_mobile_can_read_payment_status_and_history_without_provider_payload(): void
    {
        $fixture = $this->marketplaceFixture();

        $payment = $this->postJson('/api/payments', [
            'userId' => $fixture['customer']->id,
            'fundiId' => $fixture['plumberB']->id,
            'provider' => 'mock',
            'purpose' => 'SERVICE_PAYMENT',
            'payableType' => 'service_request',
            'payableId' => 123,
            'amount' => 25000,
            'currency' => 'TZS',
        ])->assertCreated()
            ->json('data.payment');

        $this->getJson('/api/payments/'.$payment['id'].'?userId='.$fixture['customer']->id)
            ->assertOk()
            ->assertJsonPath('data.payment.id', $payment['id'])
            ->assertJsonPath('data.payment.reference', $payment['reference'])
            ->assertJsonPath('data.payment.status', $payment['status'])
            ->assertJsonMissingPath('data.payment.provider_response');

        $this->getJson('/api/payments?userId='.$fixture['customer']->id.'&purpose=SERVICE_PAYMENT&payableType=service_request&payableId=123')
            ->assertOk()
            ->assertJsonPath('data.payments.0.id', $payment['id'])
            ->assertJsonPath('data.payments.0.amount', 25000);

        $otherCustomer = User::create([
            'role' => 'client',
            'name' => 'Other Customer',
            'phone' => '+255700000002',
            'email' => 'other-customer@example.test',
            'password' => Hash::make('password'),
            'phone_verified_at' => now(),
            'email_verified_at' => now(),
        ]);

        $this->getJson('/api/payments/'.$payment['id'].'?userId='.$otherCustomer->id)
            ->assertForbidden()
            ->assertJsonPath('code', 'PAYMENT_FORBIDDEN');
    }

    public function test_clickpesa_marketplace_payment_uses_provider_status_before_marking_paid(): void
    {
        config([
            'services.clickpesa.base_url' => 'https://clickpesa.test/third-parties',
            'services.clickpesa.client_id' => 'client-id',
            'services.clickpesa.api_key' => 'api-key',
        ]);

        Http::fake([
            'clickpesa.test/third-parties/generate-token' => Http::response(['token' => 'provider-token']),
            'clickpesa.test/third-parties/payments/initiate-ussd-push-request' => Http::response([
                'id' => 'CP-TXN-1',
                'status' => 'PROCESSING',
                'message' => 'USSD push sent.',
            ]),
            'clickpesa.test/third-parties/payments/*' => Http::response([
                [
                    'id' => 'CP-TXN-1',
                    'status' => 'PAID',
                    'message' => 'Payment completed.',
                ],
            ]),
        ]);

        $fixture = $this->marketplaceFixture();

        $payment = $this->postJson('/api/payments', [
            'userId' => $fixture['customer']->id,
            'fundiId' => $fixture['plumberB']->id,
            'provider' => 'clickpesa',
            'phoneNumber' => '0712345678',
            'purpose' => 'SERVICE_PAYMENT',
            'payableType' => 'service_request',
            'payableId' => 456,
            'amount' => 25000,
            'currency' => 'TZS',
        ])->assertCreated()
            ->assertJsonPath('data.payment.provider', 'clickpesa')
            ->assertJsonPath('data.payment.status', 'PROCESSING')
            ->assertJsonPath('data.payment.providerTransactionId', 'CP-TXN-1')
            ->json('data.payment');

        $this->postJson('/api/payments/callback', [
            'provider' => 'clickpesa',
            'reference' => $payment['reference'],
            'providerTransactionId' => 'CP-TXN-1',
            'eventId' => 'CP-EVENT-1',
            'status' => 'PAID',
        ])->assertOk()
            ->assertJsonPath('data.payment.status', 'PAID');

        $this->assertDatabaseHas('payments', [
            'id' => $payment['id'],
            'provider' => 'clickpesa',
            'status' => 'PAID',
            'provider_transaction_id' => 'CP-TXN-1',
        ]);
    }

    public function test_central_billing_checkout_is_idempotent_and_signed_events_settle_the_accepted_quote(): void
    {
        config([
            'services.billing.base_url' => 'https://billing.vigourtech.net',
            'services.billing.api_key' => 'test-central-api-key',
            'services.billing.application_id' => 'FUNDI_MKONONI',
            'services.billing.webhook_secret' => 'test-central-webhook-secret',
            'services.billing.service_product_code' => 'SERVICE_PAYMENT',
        ]);
        Http::fake([
            'billing.vigourtech.net/api/v1/checkout/sessions' => Http::response([
                'id' => 'central-session-1',
                'reference' => 'VIG-TEST-1',
                'provider' => 'FLUTTERWAVE',
                'paymentMethod' => 'CARD',
                'status' => 'PENDING',
                'checkoutUrl' => 'https://checkout.flutterwave.com/test-session',
            ]),
        ]);

        $fixture = $this->marketplaceFixture();
        $requestId = $this->createPipeLeakRequest($fixture)->json('data.request.id');
        $quoteId = $this->submitQuote($requestId, $fixture['plumberB']->id, 25000)->json('data.quote.id');
        $this->postJson("/api/quotes/{$quoteId}/accept", ['customerId' => $fixture['customer']->id])->assertOk();

        $input = [
            'userId' => $fixture['customer']->id,
            'fundiId' => $fixture['plumberB']->id,
            'provider' => 'central_billing',
            'idempotencyKey' => 'nearest-test-checkout-1',
            'paymentMethod' => 'CARD',
            'customerEmail' => $fixture['customer']->email,
            'purpose' => 'SERVICE_PAYMENT',
            'payableType' => 'service_request',
            'payableId' => $requestId,
            'amount' => 1,
            'currency' => 'TZS',
        ];

        $payment = $this->postJson('/api/payments', $input)
            ->assertCreated()
            ->assertJsonPath('data.payment.provider', 'central_billing')
            ->assertJsonPath('data.payment.status', 'PENDING')
            ->assertJsonPath('data.payment.checkoutUrl', 'https://checkout.flutterwave.com/test-session')
            ->json('data.payment');

        $this->postJson('/api/payments', $input)
            ->assertCreated()
            ->assertJsonPath('data.payment.id', $payment['id']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('X-Api-Key', 'test-central-api-key')
            && $request->hasHeader('Idempotency-Key', 'nearest_payment_'.$payment['id'])
            && $request['amount'] === '25000.00');
        $changedMethod = [...$input, 'idempotencyKey' => 'nearest-test-checkout-2', 'paymentMethod' => 'MOBILE_MONEY', 'network' => 'VODAFONE', 'phoneNumber' => '255700000001'];
        $this->postJson('/api/payments', $changedMethod)->assertUnprocessable();
        Http::assertSentCount(1);

        $raw = json_encode([
            'eventId' => 'central-event-1',
            'eventType' => 'payment.succeeded',
            'applicationId' => 'FUNDI_MKONONI',
            'reference' => 'VIG-TEST-1',
            'externalReference' => $payment['reference'],
            'provider' => 'FLUTTERWAVE',
            'status' => 'SUCCEEDED',
            'currency' => 'TZS',
            'amount' => '25000.00',
        ], JSON_THROW_ON_ERROR);
        $time = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $time.'.'.$raw, 'test-central-webhook-secret');

        $this->call('POST', '/api/payments/central-billing/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TIME' => $time,
            'HTTP_X_SIGNATURE' => $signature,
        ], $raw)->assertOk();

        $this->getJson('/api/payments/'.$payment['id'].'?userId='.$fixture['customer']->id)
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'PAID');
        $this->assertDatabaseHas('service_requests', ['id' => $requestId, 'payment_status' => 'PAID']);

        $this->call('POST', '/api/payments/central-billing/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TIME' => $time,
            'HTTP_X_SIGNATURE' => $signature,
        ], $raw)->assertOk();
        $this->assertDatabaseCount('payment_events', 1);

        $refundRaw = json_encode([
            'eventId' => 'central-event-refund',
            'eventType' => 'payment.refunded',
            'applicationId' => 'FUNDI_MKONONI',
            'reference' => 'VIG-TEST-1',
            'externalReference' => $payment['reference'],
            'provider' => 'FLUTTERWAVE',
            'status' => 'REFUNDED',
            'currency' => 'TZS',
            'amount' => '25000.00',
        ], JSON_THROW_ON_ERROR);
        $refundSignature = hash_hmac('sha256', $time.'.'.$refundRaw, 'test-central-webhook-secret');
        $this->call('POST', '/api/payments/central-billing/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TIME' => $time,
            'HTTP_X_SIGNATURE' => $refundSignature,
        ], $refundRaw)->assertOk();

        $lateSuccessRaw = json_encode([
            'eventId' => 'central-event-late-success',
            'eventType' => 'payment.succeeded',
            'applicationId' => 'FUNDI_MKONONI',
            'reference' => 'VIG-TEST-1',
            'externalReference' => $payment['reference'],
            'provider' => 'FLUTTERWAVE',
            'status' => 'SUCCEEDED',
            'currency' => 'TZS',
            'amount' => '25000.00',
        ], JSON_THROW_ON_ERROR);
        $lateSuccessSignature = hash_hmac('sha256', $time.'.'.$lateSuccessRaw, 'test-central-webhook-secret');
        $this->call('POST', '/api/payments/central-billing/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TIME' => $time,
            'HTTP_X_SIGNATURE' => $lateSuccessSignature,
        ], $lateSuccessRaw)->assertOk();
        $this->getJson('/api/payments/'.$payment['id'].'?userId='.$fixture['customer']->id)
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'REFUNDED');
    }

    public function test_attachments_chat_favorites_and_service_payment_link(): void
    {
        Storage::fake('local');
        $fixture = $this->marketplaceFixture();
        $requestId = $this->createPipeLeakRequest($fixture)->json('data.request.id');

        $upload = $this->post("/api/service-requests/{$requestId}/attachments", [
            'uploadedByRole' => 'customer',
            'userId' => $fixture['customer']->id,
            'attachments' => [
                UploadedFile::fake()->create('leaking-sink.jpg', 96, 'image/jpeg'),
            ],
        ], ['Accept' => 'application/json']);

        $upload->assertCreated()
            ->assertJsonPath('data.attachments.0.type', 'image')
            ->assertJsonPath('data.attachments.0.mimeType', 'image/jpeg');

        Storage::disk('local')->assertExists($upload->json('data.attachments.0.path'));
        $this->assertDatabaseHas('service_request_attachments', [
            'service_request_id' => $requestId,
            'uploaded_by_user_id' => $fixture['customer']->id,
            'type' => 'image',
            'status' => 'ACTIVE',
        ]);

        $quoteId = $this->submitQuote($requestId, $fixture['plumberB']->id, 25000)->json('data.quote.id');
        $conversationId = $this->postJson("/api/quotes/{$quoteId}/accept", [
            'customerId' => $fixture['customer']->id,
        ])->assertOk()
            ->json('data.request.conversationId');

        $this->assertNotEmpty($conversationId);
        $this->assertDatabaseHas('conversation_participants', [
            'conversation_id' => $conversationId,
            'user_id' => $fixture['customer']->id,
            'role' => 'customer',
        ]);
        $this->assertDatabaseHas('conversation_participants', [
            'conversation_id' => $conversationId,
            'technician_id' => $fixture['plumberB']->id,
            'role' => 'fundi',
        ]);

        $this->postJson("/api/conversations/{$conversationId}/messages", [
            'senderRole' => 'customer',
            'userId' => $fixture['customer']->id,
            'type' => 'text',
            'body' => 'Please bring pipe sealant.',
        ])->assertCreated()
            ->assertJsonPath('data.message.body', 'Please bring pipe sealant.');

        $this->getJson("/api/conversations/{$conversationId}/messages?fundiId=".$fixture['plumberB']->id)
            ->assertOk()
            ->assertJsonPath('data.messages.0.senderRole', 'customer');

        $this->postJson('/api/favorites', [
            'customerId' => $fixture['customer']->id,
            'fundiId' => $fixture['plumberB']->id,
        ])->assertCreated()
            ->assertJsonPath('data.favorite.fundiId', $fixture['plumberB']->id);

        $this->getJson('/api/favorites?customerId='.$fixture['customer']->id)
            ->assertOk()
            ->assertJsonPath('data.favorites.0.fundiId', $fixture['plumberB']->id);

        $payment = $this->postJson('/api/payments', [
            'userId' => $fixture['customer']->id,
            'fundiId' => $fixture['plumberB']->id,
            'provider' => 'mock',
            'purpose' => 'SERVICE_PAYMENT',
            'payableType' => 'service_request',
            'payableId' => $requestId,
            'amount' => 25000,
            'currency' => 'TZS',
        ])->assertCreated()
            ->json('data.payment');

        $this->postJson('/api/payments/callback', [
            'provider' => 'mock',
            'reference' => $payment['reference'],
            'providerTransactionId' => 'MOCK-SERVICE-TXN-1',
            'eventId' => 'MOCK-SERVICE-EVENT-1',
            'status' => 'PAID',
        ])->assertOk()
            ->assertJsonPath('data.payment.status', 'PAID');

        $this->assertDatabaseHas('service_requests', [
            'id' => $requestId,
            'payment_status' => 'PAID',
        ]);
    }

    public function test_central_billing_mobile_money_keeps_operator_phone_and_rejects_forged_or_mismatched_events(): void
    {
        config([
            'services.billing.base_url' => 'https://billing.vigourtech.net',
            'services.billing.api_key' => 'test-central-api-key',
            'services.billing.application_id' => 'FUNDI_MKONONI',
            'services.billing.webhook_secret' => 'test-central-webhook-secret',
            'services.billing.service_product_code' => 'SERVICE_PAYMENT',
        ]);
        Http::fake([
            'billing.vigourtech.net/api/v1/checkout/sessions' => Http::response([
                'id' => 'central-mobile-session-1',
                'reference' => 'VIG-MOBILE-1',
                'provider' => 'FLUTTERWAVE',
                'paymentMethod' => 'MOBILE_MONEY',
                'network' => 'Tigo',
                'status' => 'PROCESSING',
            ]),
        ]);

        $fixture = $this->marketplaceFixture();
        $requestId = $this->createPipeLeakRequest($fixture)->json('data.request.id');
        $quoteId = $this->submitQuote($requestId, $fixture['plumberB']->id, 25000)->json('data.quote.id');
        $this->postJson("/api/quotes/{$quoteId}/accept", ['customerId' => $fixture['customer']->id])->assertOk();

        $payment = $this->postJson('/api/payments', [
            'userId' => $fixture['customer']->id,
            'provider' => 'central_billing',
            'idempotencyKey' => 'nearest-mobile-checkout-1',
            'paymentMethod' => 'MOBILE_MONEY',
            'network' => 'TIGO',
            'phoneNumber' => '0712345678',
            'customerEmail' => $fixture['customer']->email,
            'purpose' => 'SERVICE_PAYMENT',
            'payableType' => 'service_request',
            'payableId' => $requestId,
            'amount' => 1,
            'currency' => 'USD',
        ])->assertCreated()
            ->assertJsonPath('data.payment.status', 'PROCESSING')
            ->assertJsonPath('data.payment.currency', 'TZS')
            ->assertJsonPath('data.payment.network', 'Tigo')
            ->json('data.payment');

        Http::assertSent(fn ($request) => $request['paymentMethod'] === 'MOBILE_MONEY'
            && $request['network'] === 'TIGO'
            && $request['phoneNumber'] === '255712345678'
            && $request['amount'] === '25000.00'
            && $request['provider'] === 'AUTO');

        $raw = json_encode([
            'eventId' => 'central-mobile-forged',
            'eventType' => 'payment.succeeded',
            'applicationId' => 'FUNDI_MKONONI',
            'reference' => 'VIG-MOBILE-1',
            'externalReference' => $payment['reference'],
            'provider' => 'FLUTTERWAVE',
            'status' => 'SUCCEEDED',
            'currency' => 'TZS',
            'amount' => '1.00',
        ], JSON_THROW_ON_ERROR);
        $time = (string) now()->timestamp;

        $this->call('POST', '/api/payments/central-billing/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TIME' => $time,
            'HTTP_X_SIGNATURE' => 'bad-signature',
        ], $raw)->assertUnauthorized();

        $signature = hash_hmac('sha256', $time.'.'.$raw, 'test-central-webhook-secret');
        $this->call('POST', '/api/payments/central-billing/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TIME' => $time,
            'HTTP_X_SIGNATURE' => $signature,
        ], $raw)->assertStatus(422);
        $this->assertDatabaseHas('payments', [
            'id' => $payment['id'],
            'status' => 'PROCESSING',
        ]);
    }

    private function createPipeLeakRequest(array $fixture)
    {
        return $this->postJson('/api/service-requests', [
            'customerId' => $fixture['customer']->id,
            'serviceId' => $fixture['pipeLeak']->id,
            'title' => 'Kitchen sink leak',
            'description' => 'Pipe under kitchen sink is leaking.',
            'lat' => -6.7247,
            'lon' => 39.2198,
            'address' => 'Mbezi Beach',
            'region' => 'Dar es Salaam',
            'district' => 'Kinondoni',
            'urgency' => 'NORMAL',
        ]);
    }

    private function submitQuote(int $requestId, int $fundiId, int $amount)
    {
        return $this->postJson("/api/service-requests/{$requestId}/quotes", [
            'fundiId' => $fundiId,
            'laborAmount' => $amount,
            'materialsAmount' => 0,
            'transportAmount' => 0,
            'otherAmount' => 0,
            'description' => 'Labor and transport included.',
            'estimatedDuration' => '2 hours',
        ])->assertCreated();
    }

    private function marketplaceFixture(): array
    {
        $category = ServiceCategory::create([
            'name' => 'Plumbing',
            'name_sw' => 'Mabomba',
            'status' => 'active',
            'sort_order' => 1,
        ]);
        $subcategory = ServiceSubcategory::create([
            'service_category_id' => $category->id,
            'name' => 'Domestic Plumbing',
            'status' => 'active',
            'sort_order' => 1,
        ]);
        $pipeLeak = Service::create([
            'service_category_id' => $category->id,
            'service_subcategory_id' => $subcategory->id,
            'name' => 'Pipe Leak Repair',
            'pricing_mode' => 'QUOTE_REQUIRED',
            'status' => 'active',
            'sort_order' => 1,
        ]);
        $electrical = Service::create([
            'service_category_id' => $category->id,
            'name' => 'Socket Installation',
            'pricing_mode' => 'QUOTE_REQUIRED',
            'status' => 'active',
            'sort_order' => 2,
        ]);

        $customer = User::create([
            'role' => 'client',
            'name' => 'Test Customer',
            'phone' => '+255700000001',
            'email' => 'customer@example.test',
            'password' => Hash::make('password'),
            'phone_verified_at' => now(),
            'email_verified_at' => now(),
        ]);

        $plumberA = $this->createFundi('Plumber A', 'plumber-a@example.test', -6.7295, 39.2192, [$pipeLeak->id]);
        $plumberB = $this->createFundi('Plumber B', 'plumber-b@example.test', -6.7310, 39.2210, [$pipeLeak->id]);
        $electrician = $this->createFundi('Electrician', 'electrician@example.test', -6.7295, 39.2192, [$electrical->id]);
        $farPlumber = $this->createFundi('Far Plumber', 'far-plumber@example.test', -6.1000, 39.1000, [$pipeLeak->id]);
        $pendingFundi = $this->createFundi('Pending Fundi', 'pending@example.test', -6.7295, 39.2192, [$pipeLeak->id], approved: false);

        return compact('category', 'pipeLeak', 'electrical', 'customer', 'plumberA', 'plumberB', 'electrician', 'farPlumber', 'pendingFundi');
    }

    private function createFundi(string $name, string $email, float $latitude, float $longitude, array $serviceIds, bool $approved = true): Technician
    {
        $user = User::create([
            'role' => 'technician',
            'name' => $name,
            'phone' => '+2557'.random_int(10000000, 99999999),
            'email' => $email,
            'password' => Hash::make('password'),
            'phone_verified_at' => now(),
            'email_verified_at' => now(),
            'blocked' => false,
        ]);

        $fundi = Technician::create([
            'user_id' => $user->id,
            'name' => $name,
            'display_name' => $name,
            'phone' => $user->phone,
            'email' => $email,
            'password' => Hash::make('password'),
            'skills' => ['Plumbing'],
            'latitude' => $latitude,
            'longitude' => $longitude,
            'base_latitude' => $latitude,
            'base_longitude' => $longitude,
            'current_latitude' => $latitude,
            'current_longitude' => $longitude,
            'service_radius_km' => 15,
            'available' => true,
            'availability_status' => 'ONLINE',
            'client_requests_blocked' => false,
            'registration_review_status' => $approved ? 'approved' : 'pending',
            'verification_status' => $approved ? 'APPROVED' : 'PENDING',
            'rating' => 4.5,
            'average_rating' => 4.5,
            'ratings_count' => 0,
            'completed_jobs_count' => 0,
            'registration_payment_status' => 'paid',
            'last_seen_at' => now(),
            'last_location_at' => now(),
        ]);

        $fundi->services()->sync(collect($serviceIds)->mapWithKeys(fn ($serviceId) => [
            $serviceId => ['status' => 'active', 'is_primary' => true],
        ])->all());

        return $fundi;
    }
}
