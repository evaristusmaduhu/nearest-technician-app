<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AcceptQuoteRequest;
use App\Http\Requests\CreateDisputeRequest;
use App\Http\Requests\CreateMarketplaceServiceRequest;
use App\Http\Requests\CreateReviewRequest;
use App\Http\Requests\FavoriteFundiRequest;
use App\Http\Requests\InitiatePaymentRequest;
use App\Http\Requests\PaymentCallbackRequest;
use App\Http\Requests\SendMessageRequest;
use App\Http\Requests\SubmitQuoteRequest;
use App\Http\Requests\UpdateJobStatusRequest;
use App\Http\Requests\UploadRequestAttachmentRequest;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Dispute;
use App\Models\Favorite;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestAttachment;
use App\Models\ServiceRequestCandidate;
use App\Models\Technician;
use App\Models\User;
use App\Services\AppSettingsService;
use App\Services\FundiMatchingService;
use App\Services\MarketplaceNotificationService;
use App\Services\MarketplaceWorkflowService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class MarketplaceApiController extends Controller
{
    public function __construct(
        private readonly FundiMatchingService $matching,
        private readonly MarketplaceWorkflowService $workflow,
        private readonly MarketplaceNotificationService $notifications,
        private readonly PaymentService $payments,
        private readonly AppSettingsService $settings,
    ) {}

    public function categories(): JsonResponse
    {
        $categories = ServiceCategory::query()
            ->with([
                'subcategories' => fn ($query) => $query->where('status', 'active')->orderBy('sort_order')->orderBy('name'),
                'subcategories.services' => fn ($query) => $query->where('status', 'active')->orderBy('sort_order')->orderBy('name'),
                'services' => fn ($query) => $query->where('status', 'active')->whereNull('service_subcategory_id')->orderBy('sort_order')->orderBy('name'),
            ])
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (ServiceCategory $category) => $this->categoryDto($category));

        return $this->success('Service categories loaded.', ['categories' => $categories]);
    }

    public function mobileConfig(): JsonResponse
    {
        $featureFlags = [
            'payments_enabled' => true,
            'subscriptions_enabled' => false,
            'lead_credits_enabled' => false,
            'wallet_enabled' => false,
            'promotions_enabled' => false,
            'live_tracking_enabled' => false,
            'scheduled_requests_enabled' => true,
            'verification_fee_enabled' => true,
        ];

        if (Schema::hasTable('feature_flags')) {
            DB::table('feature_flags')
                ->select(['key', 'enabled'])
                ->orderBy('key')
                ->get()
                ->each(function ($flag) use (&$featureFlags): void {
                    $featureFlags[(string) $flag->key] = (bool) $flag->enabled;
                });
        }

        return $this->success('Mobile configuration loaded.', [
            'config' => [
                'appName' => config('app.name', 'Fundi Mkononi'),
                'currency' => $this->settings->platformCurrency(),
                'defaultSearchRadiusKm' => $this->settings->defaultSearchRadiusKm(),
                'maximumSearchRadiusKm' => $this->settings->maximumSearchRadiusKm(),
                'minimumAndroidVersion' => config('app.minimum_android_version'),
                'latestAndroidVersion' => config('app.latest_android_version'),
                'supportPhone' => config('services.support.phone'),
                'supportEmail' => config('services.support.email'),
                'featureFlags' => $featureFlags,
            ],
        ]);
    }

    public function services(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'categoryId' => ['nullable', 'integer', 'exists:service_categories,id'],
            'category_id' => ['nullable', 'integer', 'exists:service_categories,id'],
        ]);

        $categoryId = $this->input($request, 'categoryId', 'category_id');
        $q = trim((string) ($data['q'] ?? ''));

        $services = Service::query()
            ->with(['category', 'subcategory'])
            ->where('status', 'active')
            ->when($categoryId, fn ($query) => $query->where('service_category_id', $categoryId))
            ->when($q !== '', function ($query) use ($q): void {
                $query->where(function ($query) use ($q): void {
                    $query->where('name', 'like', "%{$q}%")
                        ->orWhere('name_sw', 'like', "%{$q}%")
                        ->orWhere('description', 'like', "%{$q}%")
                        ->orWhere('description_sw', 'like', "%{$q}%");
                });
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->map(fn (Service $service) => $this->serviceDto($service));

        return $this->success('Services loaded.', ['services' => $services]);
    }

    public function nearbyFundis(Request $request): JsonResponse
    {
        $data = $request->validate([
            'serviceId' => ['required_without:service_id', 'integer', 'exists:services,id'],
            'service_id' => ['required_without:serviceId', 'integer', 'exists:services,id'],
            'lat' => ['required_without:latitude', 'numeric'],
            'latitude' => ['required_without:lat', 'numeric'],
            'lon' => ['required_without:longitude', 'numeric'],
            'longitude' => ['required_without:lon', 'numeric'],
            'urgency' => ['nullable', Rule::in(['NORMAL', 'URGENT', 'normal', 'urgent'])],
            'radiusKm' => ['nullable', 'numeric', 'min:1'],
            'radius_km' => ['nullable', 'numeric', 'min:1'],
            'customerId' => ['nullable', 'integer', 'exists:users,id'],
            'customer_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $fundis = $this->matching->match(
            serviceId: (int) $this->input($request, 'serviceId', 'service_id'),
            latitude: (float) $this->input($request, 'lat', 'latitude'),
            longitude: (float) $this->input($request, 'lon', 'longitude'),
            options: [
                'urgency' => strtoupper((string) ($data['urgency'] ?? 'NORMAL')),
                'radius_km' => $this->input($request, 'radiusKm', 'radius_km'),
                'customer_id' => $this->input($request, 'customerId', 'customer_id'),
            ],
        )->load(['services']);

        return $this->success(
            $fundis->isEmpty() ? 'No Fundi is currently available nearby.' : 'Nearby Fundis loaded.',
            ['fundis' => $fundis->map(fn (Technician $fundi) => $this->fundiDto($fundi))->values()],
            code: $fundis->isEmpty() ? 'NO_FUNDI_AVAILABLE' : null,
        );
    }

    public function showFundi(Technician $technician): JsonResponse
    {
        if (! $this->isPublicFundi($technician)) {
            return $this->failure('Fundi is not available.', 'FUNDI_NOT_AVAILABLE', 404);
        }

        return $this->success('Fundi profile loaded.', [
            'fundi' => $this->fundiDto($technician->load(['services', 'reviews' => fn ($query) => $query->where('status', 'APPROVED')->latest()->limit(10)]), publicProfile: true),
        ]);
    }

    public function serviceRequests(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customerId' => ['nullable', 'integer', 'exists:users,id'],
            'customer_id' => ['nullable', 'integer', 'exists:users,id'],
            'fundiId' => ['nullable', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['nullable', 'integer', 'exists:technicians,id'],
            'status' => ['nullable', 'string', 'max:40'],
            'activeOnly' => ['nullable', Rule::in(['1', '0', 'true', 'false', true, false, 1, 0])],
            'active_only' => ['nullable', Rule::in(['1', '0', 'true', 'false', true, false, 1, 0])],
        ]);

        $customerId = (int) ($data['customerId'] ?? $data['customer_id'] ?? 0);
        $fundiId = (int) ($data['fundiId'] ?? $data['fundi_id'] ?? 0);
        if ($customerId <= 0 && $fundiId <= 0) {
            throw ValidationException::withMessages(['customerId' => 'A customerId or fundiId is required.']);
        }

        $activeOnly = filter_var($data['activeOnly'] ?? $data['active_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $status = strtoupper((string) ($data['status'] ?? ''));
        $requests = ServiceRequest::query()
            ->with(['client', 'service', 'category', 'assignedFundi.services', 'acceptedQuote.fundi', 'attachments', 'conversation', 'quotes.fundi', 'candidates.fundi'])
            ->when($customerId > 0, fn ($query) => $query->where('client_id', $customerId))
            ->when($fundiId > 0, function ($query) use ($fundiId): void {
                $query->where(function ($query) use ($fundiId): void {
                    $query->where('assigned_fundi_id', $fundiId)
                        ->orWhereHas('candidates', fn ($candidateQuery) => $candidateQuery->where('fundi_id', $fundiId))
                        ->orWhereHas('quotes', fn ($quoteQuery) => $quoteQuery->where('fundi_id', $fundiId));
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($activeOnly, function ($query): void {
                $query->whereNotIn('status', [
                    MarketplaceWorkflowService::STATUS_COMPLETED,
                    MarketplaceWorkflowService::STATUS_CANCELLED,
                    'EXPIRED',
                ]);
            })
            ->latest()
            ->limit(100)
            ->get();

        return $this->success('Service requests loaded.', [
            'requests' => $requests->map(fn (ServiceRequest $serviceRequest) => $this->requestDto($serviceRequest))->values(),
        ]);
    }

    public function fundiLeads(Technician $technician): JsonResponse
    {
        $leads = ServiceRequestCandidate::query()
            ->with(['serviceRequest.client', 'serviceRequest.service', 'serviceRequest.category', 'serviceRequest.attachments', 'serviceRequest.quotes.fundi'])
            ->where('fundi_id', $technician->id)
            ->whereIn('status', ['NOTIFIED', 'QUOTED'])
            ->whereHas('serviceRequest', fn ($query) => $query->whereIn('status', [MarketplaceWorkflowService::STATUS_OPEN, MarketplaceWorkflowService::STATUS_QUOTING]))
            ->orderBy('rank')
            ->orderByDesc('notified_at')
            ->limit(100)
            ->get();

        return $this->success('Fundi leads loaded.', [
            'leads' => $leads->map(fn (ServiceRequestCandidate $candidate) => [
                'id' => $candidate->id,
                'requestId' => $candidate->service_request_id,
                'fundiId' => $candidate->fundi_id,
                'distanceKm' => $candidate->distance_km,
                'rank' => $candidate->rank,
                'status' => $candidate->status,
                'notifiedAt' => $candidate->notified_at?->toISOString(),
                'respondedAt' => $candidate->responded_at?->toISOString(),
                'request' => $candidate->serviceRequest ? $this->requestDto($candidate->serviceRequest) : null,
            ])->values(),
        ]);
    }

    public function createServiceRequest(CreateMarketplaceServiceRequest $request): JsonResponse
    {
        $customerId = (int) $this->input($request, 'customerId', 'customer_id');
        $serviceId = (int) $this->input($request, 'serviceId', 'service_id');
        $latitude = (float) $this->input($request, 'lat', 'latitude');
        $longitude = (float) $this->input($request, 'lon', 'longitude');
        $urgency = strtoupper((string) ($request->input('urgency', 'NORMAL')));

        $customer = User::findOrFail($customerId);
        if ($customer->blocked) {
            return $this->failure('This account has been blocked. Contact support for help.', 'ACCOUNT_BLOCKED', 403);
        }

        $service = Service::with('category')->findOrFail($serviceId);
        $serviceRequest = DB::transaction(function () use ($request, $customer, $service, $latitude, $longitude, $urgency): ServiceRequest {
            $row = ServiceRequest::create([
                'client_id' => $customer->id,
                'service_id' => $service->id,
                'category_id' => $service->service_category_id,
                'title' => $request->input('title') ?: $service->name,
                'skill' => $service->name,
                'description' => $request->input('description'),
                'status' => 'SEARCHING',
                'client_latitude' => $latitude,
                'client_longitude' => $longitude,
                'address' => $request->input('address'),
                'country' => $request->input('country', 'Tanzania'),
                'region' => $request->input('region'),
                'district' => $request->input('district'),
                'ward' => $request->input('ward'),
                'landmark' => $request->input('landmark'),
                'preferred_date' => $this->input($request, 'preferredDate', 'preferred_date'),
                'preferred_time' => $this->input($request, 'preferredTime', 'preferred_time'),
                'urgency' => $urgency,
                'budget_min' => $this->input($request, 'budgetMin', 'budget_min'),
                'budget_max' => $this->input($request, 'budgetMax', 'budget_max'),
            ]);

            $row->update(['request_number' => sprintf('SR-%06d', $row->id)]);

            return $row->fresh(['client', 'service', 'category']);
        });

        $this->storeRequestAttachments($serviceRequest, (array) $request->file('attachments', []), uploadedByUserId: $customer->id);

        $fundis = $this->matching->match($service->id, $latitude, $longitude, [
            'urgency' => $urgency,
            'radius_km' => $this->input($request, 'radiusKm', 'radius_km'),
            'customer_id' => $customer->id,
        ])->load('user');

        if ($fundis->isNotEmpty()) {
            DB::transaction(function () use ($serviceRequest, $fundis): void {
                foreach ($fundis->values() as $index => $fundi) {
                    ServiceRequestCandidate::updateOrCreate([
                        'service_request_id' => $serviceRequest->id,
                        'fundi_id' => $fundi->id,
                    ], [
                        'distance_km' => $fundi->getAttribute('distance_km'),
                        'rank' => $index + 1,
                        'status' => 'NOTIFIED',
                        'notified_at' => now(),
                    ]);
                }

                $serviceRequest->update(['status' => MarketplaceWorkflowService::STATUS_OPEN]);
            });

            foreach ($fundis as $fundi) {
                $this->notifications->notifyFundi($fundi, 'service_request', 'New nearby request', "{$customer->name} needs {$service->name}.", [
                    'requestId' => $serviceRequest->id,
                    'requestNumber' => $serviceRequest->request_number,
                    'serviceId' => $service->id,
                    'distanceKm' => (string) $fundi->getAttribute('distance_km'),
                ]);
            }
        }

        return $this->success('Service request created successfully.', [
            'request' => $this->requestDto($serviceRequest->fresh(['client', 'service', 'category', 'attachments', 'candidates.fundi'])),
            'matchedFundis' => $fundis->map(fn (Technician $fundi) => $this->fundiDto($fundi))->values(),
        ], 201, $fundis->isEmpty() ? 'NO_FUNDI_AVAILABLE' : null);
    }

    public function showServiceRequest(ServiceRequest $serviceRequest): JsonResponse
    {
        return $this->success('Service request loaded.', [
            'request' => $this->requestDto($serviceRequest->load(['client', 'service', 'category', 'assignedFundi', 'acceptedQuote', 'attachments', 'conversation', 'disputes', 'quotes.fundi', 'candidates.fundi'])),
        ]);
    }

    public function uploadRequestAttachments(UploadRequestAttachmentRequest $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $role = $this->input($request, 'uploadedByRole', 'uploaded_by_role');
        $userId = $this->input($request, 'userId', 'user_id');
        $fundiId = $this->input($request, 'fundiId', 'fundi_id');

        $this->authorizeAttachmentUpload($serviceRequest, (string) $role, $userId ? (int) $userId : null, $fundiId ? (int) $fundiId : null);

        $attachments = $this->storeRequestAttachments(
            $serviceRequest,
            (array) $request->file('attachments', []),
            uploadedByUserId: $role === 'customer' ? (int) $userId : null,
            uploadedByTechnicianId: $role === 'fundi' ? (int) $fundiId : null,
        );

        return $this->success('Attachments uploaded successfully.', [
            'attachments' => collect($attachments)->map(fn (ServiceRequestAttachment $attachment) => $this->attachmentDto($attachment))->values(),
        ], 201);
    }

    public function listQuotes(ServiceRequest $serviceRequest): JsonResponse
    {
        $quotes = $serviceRequest->quotes()->with('fundi')->latest()->get();

        return $this->success('Quotes loaded.', [
            'quotes' => $quotes->map(fn (Quote $quote) => $this->quoteDto($quote))->values(),
        ]);
    }

    public function submitQuote(SubmitQuoteRequest $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $fundiId = (int) $this->input($request, 'fundiId', 'fundi_id');
        $fundi = Technician::with('user')->findOrFail($fundiId);

        if (! in_array($serviceRequest->status, [MarketplaceWorkflowService::STATUS_OPEN, MarketplaceWorkflowService::STATUS_QUOTING], true)) {
            return $this->failure('This request is not accepting quotes.', 'REQUEST_NOT_ACCEPTING_QUOTES', 422);
        }

        $candidate = ServiceRequestCandidate::where('service_request_id', $serviceRequest->id)
            ->where('fundi_id', $fundiId)
            ->first();

        if (! $candidate) {
            return $this->failure('This Fundi was not invited to quote on this request.', 'FUNDI_NOT_ELIGIBLE', 403);
        }

        if (Quote::where('service_request_id', $serviceRequest->id)->where('fundi_id', $fundiId)->whereIn('status', ['PENDING', 'ACCEPTED'])->exists()) {
            return $this->failure('This Fundi already has an active quote for this request.', 'DUPLICATE_QUOTE', 422);
        }

        $amounts = [
            'labor_amount' => (int) $this->input($request, 'laborAmount', 'labor_amount', 0),
            'materials_amount' => (int) $this->input($request, 'materialsAmount', 'materials_amount', 0),
            'transport_amount' => (int) $this->input($request, 'transportAmount', 'transport_amount', 0),
            'other_amount' => (int) $this->input($request, 'otherAmount', 'other_amount', 0),
        ];
        $total = array_sum($amounts);
        if ($total <= 0) {
            throw ValidationException::withMessages(['totalAmount' => 'Quote amount must be greater than zero.']);
        }

        $quote = DB::transaction(function () use ($request, $serviceRequest, $fundi, $amounts, $total, $candidate): Quote {
            $quote = Quote::create([
                'service_request_id' => $serviceRequest->id,
                'fundi_id' => $fundi->id,
                ...$amounts,
                'total_amount' => $total,
                'currency' => $this->settings->platformCurrency(),
                'description' => $request->input('description'),
                'estimated_duration' => $this->input($request, 'estimatedDuration', 'estimated_duration'),
                'valid_until' => $this->input($request, 'validUntil', 'valid_until'),
                'status' => 'PENDING',
            ]);

            $candidate->update(['status' => 'QUOTED', 'responded_at' => now()]);
            $serviceRequest->update(['status' => MarketplaceWorkflowService::STATUS_QUOTING, 'responded_at' => $serviceRequest->responded_at ?? now()]);

            return $quote->fresh(['fundi', 'serviceRequest.client']);
        });

        $this->notifications->notifyUser($serviceRequest->client, 'quote_received', 'Quote received', "{$fundi->name} sent a quote for {$serviceRequest->skill}.", [
            'requestId' => $serviceRequest->id,
            'quoteId' => $quote->id,
            'amount' => (string) $quote->total_amount,
            'currency' => $quote->currency,
        ]);

        return $this->success('Quote submitted successfully.', ['quote' => $this->quoteDto($quote)], 201);
    }

    public function acceptQuote(AcceptQuoteRequest $request, Quote $quote): JsonResponse
    {
        $customerId = (int) $this->input($request, 'customerId', 'customer_id');
        $serviceRequest = $this->workflow->acceptQuote($quote, $customerId);
        $serviceRequest->load(['client', 'assignedFundi.user', 'acceptedQuote', 'conversation.participants']);

        $this->notifications->notifyFundi($serviceRequest->assignedFundi, 'quote_accepted', 'Quote accepted', "{$serviceRequest->client?->name} accepted your quote.", [
            'requestId' => $serviceRequest->id,
            'quoteId' => $serviceRequest->accepted_quote_id,
        ]);

        return $this->success('Quote accepted successfully.', [
            'request' => $this->requestDto($serviceRequest),
        ]);
    }

    public function conversations(Request $request): JsonResponse
    {
        $data = $request->validate([
            'userId' => ['nullable', 'integer', 'exists:users,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'fundiId' => ['nullable', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['nullable', 'integer', 'exists:technicians,id'],
        ]);

        $userId = (int) ($data['userId'] ?? $data['user_id'] ?? 0);
        $fundiId = (int) ($data['fundiId'] ?? $data['fundi_id'] ?? 0);
        if ($userId <= 0 && $fundiId <= 0) {
            throw ValidationException::withMessages(['userId' => 'A userId or fundiId is required.']);
        }

        $conversations = Conversation::query()
            ->with(['serviceRequest.service', 'serviceRequest.assignedFundi', 'participants'])
            ->whereHas('participants', function ($query) use ($userId, $fundiId): void {
                $query->when($userId > 0, fn ($query) => $query->orWhere('user_id', $userId))
                    ->when($fundiId > 0, fn ($query) => $query->orWhere('technician_id', $fundiId));
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get();

        return $this->success('Conversations loaded.', [
            'conversations' => $conversations->map(fn (Conversation $conversation) => $this->conversationDto($conversation))->values(),
        ]);
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate([
            'userId' => ['nullable', 'integer', 'exists:users,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'fundiId' => ['nullable', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['nullable', 'integer', 'exists:technicians,id'],
        ]);

        $userId = (int) ($data['userId'] ?? $data['user_id'] ?? 0);
        $fundiId = (int) ($data['fundiId'] ?? $data['fundi_id'] ?? 0);
        $participant = $this->conversationParticipant($conversation, $userId > 0 ? $userId : null, $fundiId > 0 ? $fundiId : null);
        if (! $participant) {
            return $this->failure('You are not part of this conversation.', 'CONVERSATION_FORBIDDEN', 403);
        }

        $participant->update(['last_read_at' => now()]);
        $messages = $conversation->messages()
            ->with(['senderUser', 'senderTechnician'])
            ->orderBy('created_at')
            ->limit(100)
            ->get();

        return $this->success('Messages loaded.', [
            'messages' => $messages->map(fn (Message $message) => $this->messageDto($message))->values(),
        ]);
    }

    public function sendMessage(SendMessageRequest $request, Conversation $conversation): JsonResponse
    {
        $role = (string) $this->input($request, 'senderRole', 'sender_role');
        $userId = $this->input($request, 'userId', 'user_id');
        $fundiId = $this->input($request, 'fundiId', 'fundi_id');
        $type = (string) $request->input('type', 'text');
        $body = trim((string) $request->input('body', ''));

        if ($type === 'text' && $body === '') {
            throw ValidationException::withMessages(['body' => 'A text message cannot be empty.']);
        }

        $participant = $this->conversationParticipant(
            $conversation,
            $role === 'customer' && $userId ? (int) $userId : null,
            $role === 'fundi' && $fundiId ? (int) $fundiId : null,
        );
        if (! $participant) {
            return $this->failure('You are not part of this conversation.', 'CONVERSATION_FORBIDDEN', 403);
        }

        $message = DB::transaction(function () use ($conversation, $role, $userId, $fundiId, $type, $body, $request): Message {
            $message = Message::create([
                'conversation_id' => $conversation->id,
                'sender_user_id' => $role === 'customer' ? (int) $userId : null,
                'sender_technician_id' => $role === 'fundi' ? (int) $fundiId : null,
                'type' => $type,
                'body' => $body !== '' ? $body : null,
                'data' => $request->input('data'),
                'status' => 'SENT',
            ]);

            $conversation->update(['last_message_at' => now()]);

            return $message->fresh(['senderUser', 'senderTechnician', 'conversation.serviceRequest.client', 'conversation.serviceRequest.assignedFundi.user']);
        });

        $this->notifyMessageRecipient($message, $role);

        return $this->success('Message sent successfully.', [
            'message' => $this->messageDto($message),
        ], 201);
    }

    public function updateJobStatus(UpdateJobStatusRequest $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $nextStatus = strtoupper((string) $request->input('status'));
        if ($nextStatus === 'ON_THE_WAY') {
            $nextStatus = MarketplaceWorkflowService::STATUS_FUNDI_ON_THE_WAY;
        }

        $actor = [
            'role' => $this->input($request, 'actorRole', 'actor_role'),
            'fundi_id' => $this->input($request, 'fundiId', 'fundi_id'),
            'customer_id' => $this->input($request, 'customerId', 'customer_id'),
            'reason' => $request->input('reason'),
        ];

        $updated = $this->workflow->transition($serviceRequest, $nextStatus, $actor)->load(['client', 'assignedFundi.user', 'acceptedQuote']);
        $this->notifyJobStatus($updated, $nextStatus, (string) $actor['role']);

        return $this->success('Job status updated successfully.', [
            'request' => $this->requestDto($updated),
        ]);
    }

    public function createReview(CreateReviewRequest $request): JsonResponse
    {
        $serviceRequest = ServiceRequest::findOrFail((int) $this->input($request, 'serviceRequestId', 'service_request_id'));
        $review = $this->workflow->createReview($serviceRequest, [
            'customer_id' => (int) $this->input($request, 'customerId', 'customer_id'),
            'rating' => (int) $request->input('rating'),
            'comment' => $request->input('comment'),
            'professionalism_rating' => $this->input($request, 'professionalismRating', 'professionalism_rating'),
            'quality_rating' => $this->input($request, 'qualityRating', 'quality_rating'),
            'punctuality_rating' => $this->input($request, 'punctualityRating', 'punctuality_rating'),
            'value_rating' => $this->input($request, 'valueRating', 'value_rating'),
        ]);

        $this->notifications->notifyFundi($review->fundi, 'review_received', 'Review received', 'A customer reviewed your completed job.', [
            'requestId' => $review->service_request_id,
            'reviewId' => $review->id,
            'rating' => (string) $review->rating,
        ]);

        return $this->success('Review submitted successfully.', [
            'review' => $this->reviewDto($review),
            'fundi' => $this->fundiDto($review->fundi->fresh(['services'])),
        ], 201);
    }

    public function favorites(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customerId' => ['required_without:customer_id', 'integer', 'exists:users,id'],
            'customer_id' => ['required_without:customerId', 'integer', 'exists:users,id'],
        ]);
        $customerId = (int) ($data['customerId'] ?? $data['customer_id']);

        $favorites = Favorite::query()
            ->with(['fundi.services'])
            ->where('customer_id', $customerId)
            ->latest()
            ->limit(100)
            ->get();

        return $this->success('Favorite Fundis loaded.', [
            'favorites' => $favorites->map(fn (Favorite $favorite) => $this->favoriteDto($favorite))->values(),
        ]);
    }

    public function storeFavorite(FavoriteFundiRequest $request): JsonResponse
    {
        $customer = User::findOrFail((int) $this->input($request, 'customerId', 'customer_id'));
        $fundi = Technician::with('services')->findOrFail((int) $this->input($request, 'fundiId', 'fundi_id'));

        if ($customer->blocked) {
            return $this->failure('This account has been blocked. Contact support for help.', 'ACCOUNT_BLOCKED', 403);
        }
        if (! $this->isPublicFundi($fundi)) {
            return $this->failure('Fundi is not available.', 'FUNDI_NOT_AVAILABLE', 404);
        }

        $favorite = Favorite::firstOrCreate([
            'customer_id' => $customer->id,
            'fundi_id' => $fundi->id,
        ]);

        return $this->success('Fundi saved successfully.', [
            'favorite' => $this->favoriteDto($favorite->fresh(['fundi.services'])),
        ], 201);
    }

    public function destroyFavorite(Request $request, Technician $technician): JsonResponse
    {
        $data = $request->validate([
            'customerId' => ['required_without:customer_id', 'integer', 'exists:users,id'],
            'customer_id' => ['required_without:customerId', 'integer', 'exists:users,id'],
        ]);
        $customerId = (int) ($data['customerId'] ?? $data['customer_id']);

        Favorite::where('customer_id', $customerId)
            ->where('fundi_id', $technician->id)
            ->delete();

        return $this->success('Fundi removed from favorites.');
    }

    public function createDispute(CreateDisputeRequest $request): JsonResponse
    {
        $serviceRequest = ServiceRequest::with(['assignedFundi.user'])->findOrFail((int) $this->input($request, 'serviceRequestId', 'service_request_id'));
        $openedBy = User::findOrFail((int) $this->input($request, 'openedBy', 'opened_by'));
        $isCustomer = (int) $serviceRequest->client_id === (int) $openedBy->id;
        $isAssignedFundi = $serviceRequest->assignedFundi?->user_id && (int) $serviceRequest->assignedFundi->user_id === (int) $openedBy->id;

        if (! $isCustomer && ! $isAssignedFundi) {
            return $this->failure('Only the customer or selected Fundi can dispute this request.', 'DISPUTE_FORBIDDEN', 403);
        }

        $dispute = DB::transaction(function () use ($request, $serviceRequest, $openedBy): Dispute {
            $dispute = Dispute::firstOrCreate([
                'service_request_id' => $serviceRequest->id,
                'opened_by' => $openedBy->id,
                'status' => 'OPEN',
            ], [
                'reason' => $request->input('reason'),
                'description' => $request->input('description'),
            ]);

            if (! in_array($serviceRequest->status, ['COMPLETED', 'CANCELLED', 'EXPIRED'], true)) {
                $serviceRequest->update(['status' => MarketplaceWorkflowService::STATUS_DISPUTED]);
            }

            return $dispute->fresh(['serviceRequest', 'openedBy']);
        });

        return $this->success('Dispute opened successfully.', [
            'dispute' => $this->disputeDto($dispute),
        ], 201);
    }

    public function initiatePayment(InitiatePaymentRequest $request): JsonResponse
    {
        try {
            $provider = strtolower((string) $request->input('provider', 'clickpesa'));
            $userId = (int) $this->input($request, 'userId', 'user_id');
            $fundiId = $this->input($request, 'fundiId', 'fundi_id');
            $payload = $request->validated();
            if ($provider === 'central_billing') {
                $customer = User::query()->findOrFail($userId);
                $payload['customerEmail'] = $payload['customerEmail'] ?? $customer->email;
                $payload['customerName'] = $payload['customerName'] ?? $customer->name;
                $payload['phoneNumber'] = $payload['phoneNumber'] ?? $payload['phone_number'] ?? $payload['payerPhone'] ?? $payload['payer_phone'] ?? $customer->phone;

                if (($payload['purpose'] ?? '') === 'SERVICE_PAYMENT') {
                    $payableType = $this->input($request, 'payableType', 'payable_type');
                    $payableId = (int) $this->input($request, 'payableId', 'payable_id');
                    $serviceRequest = ServiceRequest::query()->with('acceptedQuote')->findOrFail($payableId);
                    if ($payableType !== 'service_request' || (int) $serviceRequest->client_id !== $userId
                        || ! $serviceRequest->acceptedQuote) {
                        return $this->failure('The payment must match this customer’s accepted service quote.', 'PAYMENT_QUOTE_MISMATCH', 422);
                    }
                    if ($serviceRequest->payment_status === 'PAID') {
                        return $this->failure('This service request is already paid.', 'PAYMENT_ALREADY_SETTLED', 409);
                    }
                    $fundiId = $serviceRequest->assigned_fundi_id;
                    $payload['amount'] = (int) $serviceRequest->acceptedQuote->total_amount;
                    $payload['currency'] = strtoupper((string) $serviceRequest->acceptedQuote->currency);
                }
            }

            $payment = $this->payments->initiate([
                'user_id' => $userId,
                'fundi_id' => $fundiId,
                'provider' => $provider,
                'purpose' => $request->input('purpose'),
                'payable_type' => $this->input($request, 'payableType', 'payable_type'),
                'payable_id' => $this->input($request, 'payableId', 'payable_id'),
                'amount' => (int) ($payload['amount'] ?? $request->input('amount')),
                'currency' => strtoupper((string) ($payload['currency'] ?? $request->input('currency', $this->settings->platformCurrency()))),
                'idempotency_key' => $this->input($request, 'idempotencyKey', 'idempotency_key'),
            ], $payload);
        } catch (Throwable $exception) {
            return $this->failure($exception->getMessage(), 'PAYMENT_INITIATION_FAILED', 422);
        }

        return $this->success('Payment initiated successfully.', [
            'payment' => $this->paymentDto($payment),
        ], 201);
    }

    public function paymentCallback(PaymentCallbackRequest $request): JsonResponse
    {
        try {
            $payment = $this->payments->applyCallback($request->validated());
        } catch (Throwable $exception) {
            return $this->failure($exception->getMessage(), 'PAYMENT_CALLBACK_FAILED', 422);
        }

        return $this->success('Payment callback processed successfully.', [
            'payment' => $this->paymentDto($payment),
        ]);
    }

    public function payments(Request $request): JsonResponse
    {
        $data = $request->validate([
            'userId' => ['nullable', 'integer', 'exists:users,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'fundiId' => ['nullable', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['nullable', 'integer', 'exists:technicians,id'],
            'purpose' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'string', 'max:40'],
            'payableType' => ['nullable', 'string', 'max:120'],
            'payable_type' => ['nullable', 'string', 'max:120'],
            'payableId' => ['nullable', 'integer'],
            'payable_id' => ['nullable', 'integer'],
        ]);

        $userId = (int) ($data['userId'] ?? $data['user_id'] ?? 0);
        $fundiId = (int) ($data['fundiId'] ?? $data['fundi_id'] ?? 0);
        if ($userId <= 0 && $fundiId <= 0) {
            throw ValidationException::withMessages(['userId' => 'A userId or fundiId is required.']);
        }

        $purpose = strtoupper((string) ($data['purpose'] ?? ''));
        $status = strtoupper((string) ($data['status'] ?? ''));
        $payableType = (string) ($data['payableType'] ?? $data['payable_type'] ?? '');
        $payableId = (int) ($data['payableId'] ?? $data['payable_id'] ?? 0);

        $payments = Payment::query()
            ->when($userId > 0, fn ($query) => $query->where('user_id', $userId))
            ->when($fundiId > 0, fn ($query) => $query->where('fundi_id', $fundiId))
            ->when($purpose !== '', fn ($query) => $query->where('purpose', $purpose))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($payableType !== '', fn ($query) => $query->where('payable_type', $payableType))
            ->when($payableId > 0, fn ($query) => $query->where('payable_id', $payableId))
            ->latest()
            ->limit(100)
            ->get();

        return $this->success('Payments loaded.', [
            'payments' => $payments->map(fn (Payment $payment) => $this->paymentDto($payment))->values(),
        ]);
    }

    public function showPayment(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate([
            'userId' => ['nullable', 'integer', 'exists:users,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'fundiId' => ['nullable', 'integer', 'exists:technicians,id'],
            'fundi_id' => ['nullable', 'integer', 'exists:technicians,id'],
        ]);

        $userId = (int) ($data['userId'] ?? $data['user_id'] ?? 0);
        $fundiId = (int) ($data['fundiId'] ?? $data['fundi_id'] ?? 0);
        if ($userId <= 0 && $fundiId <= 0) {
            throw ValidationException::withMessages(['userId' => 'A userId or fundiId is required.']);
        }

        $belongsToUser = $userId > 0 && (int) $payment->user_id === $userId;
        $belongsToFundi = $fundiId > 0 && (int) $payment->fundi_id === $fundiId;
        if (! $belongsToUser && ! $belongsToFundi) {
            return $this->failure('Payment is not accessible for this account.', 'PAYMENT_FORBIDDEN', 403);
        }

        if (in_array($payment->status, ['PENDING', 'PROCESSING'], true)) {
            try {
                $payment = $this->payments->refresh($payment);
            } catch (Throwable) {
                $payment = $payment->fresh();
            }
        }

        return $this->success('Payment loaded.', [
            'payment' => $this->paymentDto($payment),
        ]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $data = $request->validate([
            'userId' => ['required_without:user_id', 'integer', 'exists:users,id'],
            'user_id' => ['required_without:userId', 'integer', 'exists:users,id'],
        ]);
        $userId = (int) ($data['userId'] ?? $data['user_id']);

        $notifications = Notification::where('user_id', $userId)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn ($notification) => [
                'id' => $notification->id,
                'type' => $notification->type,
                'title' => $notification->title,
                'body' => $notification->body,
                'data' => $notification->data,
                'pushStatus' => $notification->push_status,
                'readAt' => $notification->read_at?->toISOString(),
                'createdAt' => $notification->created_at?->toISOString(),
            ]);

        return $this->success('Notifications loaded.', ['notifications' => $notifications]);
    }

    private function notifyJobStatus(ServiceRequest $serviceRequest, string $status, string $actorRole): void
    {
        $title = Str::headline(strtolower($status));
        $body = "Job {$serviceRequest->request_number} is now {$title}.";

        if ($actorRole === 'fundi') {
            $this->notifications->notifyUser($serviceRequest->client, 'job_status', $title, $body, [
                'requestId' => $serviceRequest->id,
                'status' => $status,
            ]);

            return;
        }

        $this->notifications->notifyFundi($serviceRequest->assignedFundi, 'job_status', $title, $body, [
            'requestId' => $serviceRequest->id,
            'status' => $status,
        ]);
    }

    private function authorizeAttachmentUpload(ServiceRequest $serviceRequest, string $role, ?int $userId, ?int $fundiId): void
    {
        if ($role === 'customer') {
            if (! $userId || (int) $serviceRequest->client_id !== $userId) {
                throw ValidationException::withMessages(['userId' => 'Only the customer can upload attachments for this request.']);
            }

            return;
        }

        if ($role === 'fundi') {
            if (! $fundiId || (int) $serviceRequest->assigned_fundi_id !== $fundiId) {
                throw ValidationException::withMessages(['fundiId' => 'Only the selected Fundi can upload attachments for this request.']);
            }

            return;
        }

        throw ValidationException::withMessages(['uploadedByRole' => 'Unsupported attachment uploader role.']);
    }

    /**
     * @param  array<int, UploadedFile|mixed>  $files
     * @return array<int, ServiceRequestAttachment>
     */
    private function storeRequestAttachments(ServiceRequest $serviceRequest, array $files, ?int $uploadedByUserId = null, ?int $uploadedByTechnicianId = null): array
    {
        $attachments = [];
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $mime = $file->getMimeType() ?: 'application/octet-stream';
            $path = $file->store("service-request-attachments/{$serviceRequest->id}", 'local');
            $attachments[] = ServiceRequestAttachment::create([
                'service_request_id' => $serviceRequest->id,
                'uploaded_by_user_id' => $uploadedByUserId,
                'uploaded_by_technician_id' => $uploadedByTechnicianId,
                'type' => $this->attachmentType($mime),
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $mime,
                'size' => $file->getSize() ?: 0,
                'status' => 'ACTIVE',
            ]);
        }

        return $attachments;
    }

    private function attachmentType(string $mime): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            default => 'document',
        };
    }

    private function conversationParticipant(Conversation $conversation, ?int $userId, ?int $fundiId): ?ConversationParticipant
    {
        $conversation->loadMissing('participants');

        return $conversation->participants->first(function (ConversationParticipant $participant) use ($userId, $fundiId): bool {
            if ($userId && (int) $participant->user_id === $userId) {
                return true;
            }

            return $fundiId && (int) $participant->technician_id === $fundiId;
        });
    }

    private function notifyMessageRecipient(Message $message, string $senderRole): void
    {
        $message->loadMissing('conversation.serviceRequest.client', 'conversation.serviceRequest.assignedFundi.user');
        $serviceRequest = $message->conversation?->serviceRequest;
        if (! $serviceRequest) {
            return;
        }

        $body = $message->body ?: 'New marketplace message.';
        if ($senderRole === 'customer') {
            $this->notifications->notifyFundi($serviceRequest->assignedFundi, 'chat_message', 'New message', $body, [
                'conversationId' => $message->conversation_id,
                'requestId' => $serviceRequest->id,
            ]);

            return;
        }

        $this->notifications->notifyUser($serviceRequest->client, 'chat_message', 'New message', $body, [
            'conversationId' => $message->conversation_id,
            'requestId' => $serviceRequest->id,
        ]);
    }

    private function isPublicFundi(Technician $technician): bool
    {
        return ! $technician->client_requests_blocked
            && ! $technician->user?->blocked
            && in_array($technician->registration_review_status, ['approved', null], true)
            && in_array($technician->verification_status, ['APPROVED', null], true);
    }

    private function categoryDto(ServiceCategory $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'nameSw' => $category->name_sw,
            'description' => $category->description,
            'icon' => $category->icon,
            'image' => $category->image,
            'sortOrder' => $category->sort_order,
            'subcategories' => $category->subcategories->map(fn ($subcategory) => [
                'id' => $subcategory->id,
                'name' => $subcategory->name,
                'nameSw' => $subcategory->name_sw,
                'description' => $subcategory->description,
                'icon' => $subcategory->icon,
                'image' => $subcategory->image,
                'sortOrder' => $subcategory->sort_order,
                'services' => $subcategory->services->map(fn (Service $service) => $this->serviceDto($service))->values(),
            ])->values(),
            'services' => $category->services->map(fn (Service $service) => $this->serviceDto($service))->values(),
        ];
    }

    private function serviceDto(Service $service): array
    {
        return [
            'id' => $service->id,
            'categoryId' => $service->service_category_id,
            'subcategoryId' => $service->service_subcategory_id,
            'name' => $service->name,
            'nameSw' => $service->name_sw,
            'description' => $service->description,
            'pricingMode' => $service->pricing_mode,
            'fixedPriceAmount' => $service->fixed_price_amount,
            'currency' => $service->currency,
            'icon' => $service->icon,
            'image' => $service->image,
        ];
    }

    private function fundiDto(Technician $fundi, bool $publicProfile = false): array
    {
        return [
            'id' => $fundi->id,
            'name' => $fundi->display_name ?: $fundi->name,
            'photo' => $fundi->image,
            'bio' => $publicProfile ? $fundi->bio : null,
            'experienceYears' => $fundi->experience_years,
            'availabilityStatus' => $fundi->availability_status,
            'verified' => $fundi->verification_status === 'APPROVED',
            'rating' => (float) ($fundi->average_rating ?: $fundi->rating),
            'ratingsCount' => (int) $fundi->ratings_count,
            'completedJobs' => (int) $fundi->completed_jobs_count,
            'serviceRadiusKm' => (int) $fundi->service_radius_km,
            'distanceKm' => $fundi->getAttribute('distance_km'),
            'services' => $fundi->relationLoaded('services')
                ? $fundi->services->map(fn (Service $service) => $this->serviceDto($service))->values()
                : [],
            'reviews' => $publicProfile && $fundi->relationLoaded('reviews')
                ? $fundi->reviews->map(fn (Review $review) => $this->reviewDto($review))->values()
                : [],
        ];
    }

    private function requestDto(ServiceRequest $serviceRequest): array
    {
        return [
            'id' => $serviceRequest->id,
            'requestNumber' => $serviceRequest->request_number,
            'customerId' => $serviceRequest->client_id,
            'serviceId' => $serviceRequest->service_id,
            'categoryId' => $serviceRequest->category_id,
            'title' => $serviceRequest->title,
            'description' => $serviceRequest->description,
            'status' => $serviceRequest->status,
            'urgency' => $serviceRequest->urgency,
            'address' => $serviceRequest->address,
            'region' => $serviceRequest->region,
            'district' => $serviceRequest->district,
            'ward' => $serviceRequest->ward,
            'preferredDate' => $serviceRequest->preferred_date?->toDateString(),
            'preferredTime' => $serviceRequest->preferred_time,
            'budgetMin' => $serviceRequest->budget_min,
            'budgetMax' => $serviceRequest->budget_max,
            'assignedFundiId' => $serviceRequest->assigned_fundi_id,
            'acceptedQuoteId' => $serviceRequest->accepted_quote_id,
            'paymentStatus' => $serviceRequest->payment_status ?? 'UNPAID',
            'paymentId' => $serviceRequest->payment_id,
            'paidAt' => $serviceRequest->paid_at?->toISOString(),
            'conversationId' => $serviceRequest->relationLoaded('conversation') ? $serviceRequest->conversation?->id : null,
            'service' => $serviceRequest->relationLoaded('service') && $serviceRequest->service ? $this->serviceDto($serviceRequest->service) : null,
            'assignedFundi' => $serviceRequest->relationLoaded('assignedFundi') && $serviceRequest->assignedFundi ? $this->fundiDto($serviceRequest->assignedFundi) : null,
            'acceptedQuote' => $serviceRequest->relationLoaded('acceptedQuote') && $serviceRequest->acceptedQuote ? $this->quoteDto($serviceRequest->acceptedQuote) : null,
            'attachments' => $serviceRequest->relationLoaded('attachments') ? $serviceRequest->attachments->map(fn (ServiceRequestAttachment $attachment) => $this->attachmentDto($attachment))->values() : [],
            'quotes' => $serviceRequest->relationLoaded('quotes') ? $serviceRequest->quotes->map(fn (Quote $quote) => $this->quoteDto($quote))->values() : [],
            'candidates' => $serviceRequest->relationLoaded('candidates') ? $serviceRequest->candidates->map(fn (ServiceRequestCandidate $candidate) => [
                'fundiId' => $candidate->fundi_id,
                'distanceKm' => $candidate->distance_km,
                'rank' => $candidate->rank,
                'status' => $candidate->status,
                'fundi' => $candidate->relationLoaded('fundi') && $candidate->fundi ? $this->fundiDto($candidate->fundi) : null,
            ])->values() : [],
            'disputes' => $serviceRequest->relationLoaded('disputes') ? $serviceRequest->disputes->map(fn (Dispute $dispute) => $this->disputeDto($dispute))->values() : [],
            'confirmedAt' => $serviceRequest->confirmed_at?->toISOString(),
            'onTheWayAt' => $serviceRequest->on_the_way_at?->toISOString(),
            'arrivedAt' => $serviceRequest->arrived_at?->toISOString(),
            'startedAt' => $serviceRequest->started_at?->toISOString(),
            'fundiCompletedAt' => $serviceRequest->fundi_completed_at?->toISOString(),
            'customerConfirmedAt' => $serviceRequest->customer_confirmed_at?->toISOString(),
            'completedAt' => $serviceRequest->completed_at?->toISOString(),
            'createdAt' => $serviceRequest->created_at?->toISOString(),
        ];
    }

    private function quoteDto(Quote $quote): array
    {
        return [
            'id' => $quote->id,
            'serviceRequestId' => $quote->service_request_id,
            'fundiId' => $quote->fundi_id,
            'laborAmount' => $quote->labor_amount,
            'materialsAmount' => $quote->materials_amount,
            'transportAmount' => $quote->transport_amount,
            'otherAmount' => $quote->other_amount,
            'totalAmount' => $quote->total_amount,
            'currency' => $quote->currency,
            'description' => $quote->description,
            'estimatedDuration' => $quote->estimated_duration,
            'validUntil' => $quote->valid_until?->toISOString(),
            'status' => $quote->status,
            'fundi' => $quote->relationLoaded('fundi') && $quote->fundi ? $this->fundiDto($quote->fundi) : null,
            'createdAt' => $quote->created_at?->toISOString(),
        ];
    }

    private function reviewDto(Review $review): array
    {
        return [
            'id' => $review->id,
            'serviceRequestId' => $review->service_request_id,
            'customerId' => $review->customer_id,
            'fundiId' => $review->fundi_id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'professionalismRating' => $review->professionalism_rating,
            'qualityRating' => $review->quality_rating,
            'punctualityRating' => $review->punctuality_rating,
            'valueRating' => $review->value_rating,
            'status' => $review->status,
            'createdAt' => $review->created_at?->toISOString(),
        ];
    }

    private function attachmentDto(ServiceRequestAttachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'serviceRequestId' => $attachment->service_request_id,
            'type' => $attachment->type,
            'path' => $attachment->path,
            'originalName' => $attachment->original_name,
            'mimeType' => $attachment->mime_type,
            'size' => $attachment->size,
            'status' => $attachment->status,
            'createdAt' => $attachment->created_at?->toISOString(),
        ];
    }

    private function conversationDto(Conversation $conversation): array
    {
        $lastMessage = $conversation->messages()->latest()->first();

        return [
            'id' => $conversation->id,
            'serviceRequestId' => $conversation->service_request_id,
            'status' => $conversation->status,
            'lastMessageAt' => $conversation->last_message_at?->toISOString(),
            'request' => $conversation->relationLoaded('serviceRequest') && $conversation->serviceRequest ? $this->requestDto($conversation->serviceRequest) : null,
            'participants' => $conversation->relationLoaded('participants')
                ? $conversation->participants->map(fn (ConversationParticipant $participant) => [
                    'userId' => $participant->user_id,
                    'fundiId' => $participant->technician_id,
                    'role' => $participant->role,
                    'lastReadAt' => $participant->last_read_at?->toISOString(),
                ])->values()
                : [],
            'lastMessage' => $lastMessage ? $this->messageDto($lastMessage) : null,
            'createdAt' => $conversation->created_at?->toISOString(),
        ];
    }

    private function messageDto(Message $message): array
    {
        return [
            'id' => $message->id,
            'conversationId' => $message->conversation_id,
            'senderRole' => $message->sender_technician_id ? 'fundi' : 'customer',
            'senderUserId' => $message->sender_user_id,
            'senderFundiId' => $message->sender_technician_id,
            'type' => $message->type,
            'body' => $message->body,
            'data' => $message->data,
            'attachmentPath' => $message->attachment_path,
            'status' => $message->status,
            'createdAt' => $message->created_at?->toISOString(),
        ];
    }

    private function favoriteDto(Favorite $favorite): array
    {
        return [
            'id' => $favorite->id,
            'customerId' => $favorite->customer_id,
            'fundiId' => $favorite->fundi_id,
            'fundi' => $favorite->relationLoaded('fundi') && $favorite->fundi ? $this->fundiDto($favorite->fundi) : null,
            'createdAt' => $favorite->created_at?->toISOString(),
        ];
    }

    private function disputeDto(Dispute $dispute): array
    {
        return [
            'id' => $dispute->id,
            'serviceRequestId' => $dispute->service_request_id,
            'openedBy' => $dispute->opened_by,
            'reason' => $dispute->reason,
            'description' => $dispute->description,
            'status' => $dispute->status,
            'assignedAdminId' => $dispute->assigned_admin_id,
            'resolution' => $dispute->resolution,
            'resolvedAt' => $dispute->resolved_at?->toISOString(),
            'createdAt' => $dispute->created_at?->toISOString(),
        ];
    }

    private function paymentDto(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'reference' => $payment->reference,
            'provider' => $payment->provider,
            'providerTransactionId' => $payment->provider_transaction_id,
            'actualProvider' => $payment->provider_response['actualProvider'] ?? null,
            'paymentMethod' => $payment->provider_response['paymentMethod'] ?? null,
            'network' => $payment->provider_response['network'] ?? null,
            'checkoutUrl' => $payment->provider_response['checkoutUrl'] ?? null,
            'purpose' => $payment->purpose,
            'payableType' => $payment->payable_type,
            'payableId' => $payment->payable_id,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'status' => $payment->status,
            'paidAt' => $payment->paid_at?->toISOString(),
            'createdAt' => $payment->created_at?->toISOString(),
        ];
    }

    private function input(Request $request, string $camel, string $snake, mixed $default = null): mixed
    {
        return $request->input($camel, $request->input($snake, $default));
    }

    private function success(string $message, array $data = [], int $status = 200, ?string $code = null): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            ...($code ? ['code' => $code] : []),
            'data' => $data,
        ], $status);
    }

    private function failure(string $message, string $code, int $status, array $errors = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'code' => $code,
            'errors' => $errors,
        ], $status);
    }
}
