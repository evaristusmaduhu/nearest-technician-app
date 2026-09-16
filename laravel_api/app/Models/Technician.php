<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'name',
    'display_name',
    'nida',
    'phone',
    'email',
    'password',
    'device_token',
    'skills',
    'image',
    'bio',
    'experience_years',
    'nida_id_image',
    'face_image',
    'registration_review_status',
    'verification_status',
    'registration_review_note',
    'registration_reviewed_at',
    'registration_reviewed_by',
    'latitude',
    'longitude',
    'service_radius_km',
    'base_latitude',
    'base_longitude',
    'current_latitude',
    'current_longitude',
    'available',
    'availability_status',
    'client_requests_blocked',
    'client_requests_blocked_reason',
    'rating',
    'average_rating',
    'ratings_count',
    'completed_jobs_count',
    'response_rate',
    'registration_fee_amount',
    'registration_fee_currency',
    'registration_payment_status',
    'registration_payment_order_reference',
    'registration_payment_id',
    'registration_payment_response',
    'registration_payment_requested_at',
    'last_seen_at',
    'last_location_at',
    'service_regions',
])]
class Technician extends Model
{
    protected function casts(): array
    {
        return [
            'skills' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
            'service_radius_km' => 'integer',
            'base_latitude' => 'float',
            'base_longitude' => 'float',
            'current_latitude' => 'float',
            'current_longitude' => 'float',
            'available' => 'boolean',
            'client_requests_blocked' => 'boolean',
            'rating' => 'float',
            'average_rating' => 'float',
            'ratings_count' => 'integer',
            'completed_jobs_count' => 'integer',
            'response_rate' => 'float',
            'registration_fee_amount' => 'integer',
            'registration_payment_response' => 'array',
            'registration_payment_requested_at' => 'datetime',
            'registration_reviewed_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_location_at' => 'datetime',
            'service_regions' => 'array',
            'password' => 'hashed',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function serviceRequests(): HasMany
    {
        return $this->hasMany(ServiceRequest::class);
    }

    public function assignedServiceRequests(): HasMany
    {
        return $this->hasMany(ServiceRequest::class, 'assigned_fundi_id');
    }

    public function services()
    {
        return $this->belongsToMany(Service::class, 'fundi_services')
            ->withPivot(['is_primary', 'status'])
            ->withTimestamps();
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'fundi_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'fundi_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function favoritedBy(): HasMany
    {
        return $this->hasMany(Favorite::class, 'fundi_id');
    }

    public function conversationParticipations(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }
}
