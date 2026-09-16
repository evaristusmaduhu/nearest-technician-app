<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Dispute;
use App\Models\Quote;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\Technician;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketplaceWorkflowService
{
    public const STATUS_OPEN = 'OPEN';

    public const STATUS_QUOTING = 'QUOTING';

    public const STATUS_CONFIRMED = 'CONFIRMED';

    public const STATUS_FUNDI_ON_THE_WAY = 'FUNDI_ON_THE_WAY';

    public const STATUS_ARRIVED = 'ARRIVED';

    public const STATUS_IN_PROGRESS = 'IN_PROGRESS';

    public const STATUS_AWAITING_COMPLETION = 'AWAITING_COMPLETION_CONFIRMATION';

    public const STATUS_COMPLETED = 'COMPLETED';

    public const STATUS_CANCELLED = 'CANCELLED';

    public const STATUS_DISPUTED = 'DISPUTED';

    public function acceptQuote(Quote $quote, int $customerId): ServiceRequest
    {
        return DB::transaction(function () use ($quote, $customerId): ServiceRequest {
            $quote = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            $serviceRequest = ServiceRequest::query()
                ->whereKey($quote->service_request_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $serviceRequest->client_id !== $customerId) {
                throw ValidationException::withMessages(['customerId' => 'This request belongs to another customer.']);
            }

            if ((int) $serviceRequest->accepted_quote_id > 0 || ! in_array($serviceRequest->status, [self::STATUS_OPEN, self::STATUS_QUOTING], true)) {
                throw ValidationException::withMessages(['quote' => 'A Fundi has already been selected for this request.']);
            }

            if ($quote->status !== 'PENDING') {
                throw ValidationException::withMessages(['quote' => 'Only pending quotes can be accepted.']);
            }

            if ($quote->valid_until && $quote->valid_until->isPast()) {
                $quote->update(['status' => 'EXPIRED']);
                throw ValidationException::withMessages(['quote' => 'This quote has expired.']);
            }

            $quote->update(['status' => 'ACCEPTED', 'accepted_at' => now()]);
            Quote::where('service_request_id', $serviceRequest->id)
                ->where('id', '!=', $quote->id)
                ->where('status', 'PENDING')
                ->update(['status' => 'REJECTED', 'updated_at' => now()]);

            DB::table('service_request_candidates')
                ->where('service_request_id', $serviceRequest->id)
                ->where('fundi_id', $quote->fundi_id)
                ->update(['status' => 'SELECTED', 'responded_at' => now(), 'updated_at' => now()]);

            DB::table('service_request_candidates')
                ->where('service_request_id', $serviceRequest->id)
                ->where('fundi_id', '!=', $quote->fundi_id)
                ->whereIn('status', ['NOTIFIED', 'QUOTED'])
                ->update(['status' => 'REJECTED', 'updated_at' => now()]);

            $serviceRequest->update([
                'accepted_quote_id' => $quote->id,
                'assigned_fundi_id' => $quote->fundi_id,
                'technician_id' => $quote->fundi_id,
                'status' => self::STATUS_CONFIRMED,
                'confirmed_at' => now(),
            ]);

            $this->ensureConversation($serviceRequest->fresh(['client', 'assignedFundi.user']));

            return $serviceRequest->fresh(['client', 'assignedFundi', 'acceptedQuote']);
        });
    }

    public function transition(ServiceRequest $serviceRequest, string $nextStatus, array $actor): ServiceRequest
    {
        return DB::transaction(function () use ($serviceRequest, $nextStatus, $actor): ServiceRequest {
            $serviceRequest = ServiceRequest::query()->whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();
            $nextStatus = strtoupper($nextStatus);
            $current = strtoupper((string) $serviceRequest->status);

            $allowed = [
                self::STATUS_CONFIRMED => [self::STATUS_FUNDI_ON_THE_WAY, self::STATUS_CANCELLED],
                self::STATUS_FUNDI_ON_THE_WAY => [self::STATUS_ARRIVED, self::STATUS_CANCELLED],
                self::STATUS_ARRIVED => [self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED],
                self::STATUS_IN_PROGRESS => [self::STATUS_AWAITING_COMPLETION, self::STATUS_DISPUTED],
                self::STATUS_AWAITING_COMPLETION => [self::STATUS_COMPLETED, self::STATUS_DISPUTED],
            ];

            if (! in_array($nextStatus, $allowed[$current] ?? [], true)) {
                throw ValidationException::withMessages(['status' => "Cannot transition service request from {$current} to {$nextStatus}."]);
            }

            $this->authorizeTransition($serviceRequest, $nextStatus, $actor);

            $updates = ['status' => $nextStatus];
            match ($nextStatus) {
                self::STATUS_FUNDI_ON_THE_WAY => $updates['on_the_way_at'] = now(),
                self::STATUS_ARRIVED => $updates['arrived_at'] = now(),
                self::STATUS_IN_PROGRESS => $updates['started_at'] = now(),
                self::STATUS_AWAITING_COMPLETION => $updates['fundi_completed_at'] = now(),
                self::STATUS_COMPLETED => $updates['customer_confirmed_at'] = $updates['completed_at'] = now(),
                self::STATUS_CANCELLED => $updates['cancelled_at'] = now(),
                default => null,
            };

            if ($nextStatus === self::STATUS_CANCELLED) {
                $updates['cancelled_by'] = $actor['role'] ?? 'unknown';
                $updates['cancellation_reason'] = $actor['reason'] ?? null;
            }

            $serviceRequest->update($updates);
            if ($nextStatus === self::STATUS_DISPUTED) {
                Dispute::firstOrCreate([
                    'service_request_id' => $serviceRequest->id,
                    'opened_by' => (int) ($actor['customer_id'] ?? $serviceRequest->client_id),
                    'status' => 'OPEN',
                ], [
                    'reason' => $actor['reason'] ?? 'Customer reported a problem',
                    'description' => $actor['description'] ?? null,
                ]);
            }

            if ($nextStatus === self::STATUS_COMPLETED && $serviceRequest->assigned_fundi_id) {
                $this->recalculateFundiStats(Technician::find($serviceRequest->assigned_fundi_id));
            }

            return $serviceRequest->fresh(['client', 'assignedFundi', 'acceptedQuote']);
        });
    }

    public function createReview(ServiceRequest $serviceRequest, array $data): Review
    {
        return DB::transaction(function () use ($serviceRequest, $data): Review {
            $serviceRequest = ServiceRequest::query()->whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();
            if ($serviceRequest->status !== self::STATUS_COMPLETED) {
                throw ValidationException::withMessages(['serviceRequestId' => 'Only completed jobs can be reviewed.']);
            }

            if ((int) $serviceRequest->client_id !== (int) $data['customer_id']) {
                throw ValidationException::withMessages(['customerId' => 'This request belongs to another customer.']);
            }

            if (! $serviceRequest->assigned_fundi_id) {
                throw ValidationException::withMessages(['serviceRequestId' => 'This request has no selected Fundi.']);
            }

            if (Review::where('service_request_id', $serviceRequest->id)->exists()) {
                throw ValidationException::withMessages(['serviceRequestId' => 'This job has already been reviewed.']);
            }

            $review = Review::create([
                'service_request_id' => $serviceRequest->id,
                'customer_id' => $serviceRequest->client_id,
                'fundi_id' => $serviceRequest->assigned_fundi_id,
                'rating' => (int) $data['rating'],
                'comment' => $data['comment'] ?? null,
                'professionalism_rating' => $data['professionalism_rating'] ?? null,
                'quality_rating' => $data['quality_rating'] ?? null,
                'punctuality_rating' => $data['punctuality_rating'] ?? null,
                'value_rating' => $data['value_rating'] ?? null,
                'status' => 'APPROVED',
            ]);

            $this->recalculateFundiStats($review->fundi);

            return $review->fresh(['serviceRequest', 'fundi']);
        });
    }

    public function recalculateFundiStats(?Technician $fundi): void
    {
        if (! $fundi) {
            return;
        }

        $ratingStats = Review::where('fundi_id', $fundi->id)
            ->where('status', 'APPROVED')
            ->selectRaw('AVG(rating) as average_rating, COUNT(*) as ratings_count')
            ->first();

        $completedJobs = ServiceRequest::where('assigned_fundi_id', $fundi->id)
            ->where('status', self::STATUS_COMPLETED)
            ->count();

        $averageRating = round((float) ($ratingStats->average_rating ?? 0), 2);
        $ratingsCount = (int) ($ratingStats->ratings_count ?? 0);

        $fundi->update([
            'average_rating' => $averageRating,
            'rating' => $ratingsCount > 0 ? $averageRating : $fundi->rating,
            'ratings_count' => $ratingsCount,
            'completed_jobs_count' => $completedJobs,
        ]);
    }

    public function ensureConversation(ServiceRequest $serviceRequest): Conversation
    {
        $conversation = Conversation::firstOrCreate([
            'service_request_id' => $serviceRequest->id,
        ], [
            'status' => 'ACTIVE',
        ]);

        $conversation->participants()->updateOrCreate([
            'user_id' => $serviceRequest->client_id,
        ], [
            'technician_id' => null,
            'role' => 'customer',
        ]);

        $fundi = $serviceRequest->assignedFundi ?: Technician::find($serviceRequest->assigned_fundi_id);
        if ($fundi) {
            $conversation->participants()->updateOrCreate([
                'technician_id' => $fundi->id,
            ], [
                'user_id' => $fundi->user_id,
                'role' => 'fundi',
            ]);
        }

        return $conversation->fresh(['participants']);
    }

    private function authorizeTransition(ServiceRequest $serviceRequest, string $nextStatus, array $actor): void
    {
        $role = $actor['role'] ?? null;
        $fundiId = isset($actor['fundi_id']) ? (int) $actor['fundi_id'] : null;
        $customerId = isset($actor['customer_id']) ? (int) $actor['customer_id'] : null;

        if (in_array($nextStatus, [self::STATUS_FUNDI_ON_THE_WAY, self::STATUS_ARRIVED, self::STATUS_IN_PROGRESS, self::STATUS_AWAITING_COMPLETION], true)) {
            if ($role !== 'fundi' || (int) $serviceRequest->assigned_fundi_id !== $fundiId) {
                throw ValidationException::withMessages(['fundiId' => 'Only the selected Fundi can make this job update.']);
            }
        }

        if (in_array($nextStatus, [self::STATUS_COMPLETED, self::STATUS_DISPUTED], true)) {
            if ($role !== 'customer' || (int) $serviceRequest->client_id !== $customerId) {
                throw ValidationException::withMessages(['customerId' => 'Only the customer can confirm completion or dispute this job.']);
            }
        }
    }
}
