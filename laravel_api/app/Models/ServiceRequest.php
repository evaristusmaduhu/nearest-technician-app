<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'client_id',
    'technician_id',
    'request_number',
    'service_id',
    'category_id',
    'title',
    'skill',
    'description',
    'status',
    'client_latitude',
    'client_longitude',
    'address',
    'country',
    'region',
    'district',
    'ward',
    'landmark',
    'preferred_date',
    'preferred_time',
    'urgency',
    'budget_min',
    'budget_max',
    'assigned_fundi_id',
    'accepted_quote_id',
    'payment_id',
    'payment_status',
    'paid_at',
    'technician_latitude_at_request',
    'technician_longitude_at_request',
    'distance_km',
    'response_message',
    'client_rating',
    'client_report',
    'responded_at',
    'completed_at',
    'confirmed_at',
    'on_the_way_at',
    'arrived_at',
    'started_at',
    'fundi_completed_at',
    'customer_confirmed_at',
    'cancelled_by',
    'cancellation_reason',
    'cancelled_at',
    'expired_at',
])]
class ServiceRequest extends Model
{
    protected function casts(): array
    {
        return [
            'client_latitude' => 'float',
            'client_longitude' => 'float',
            'preferred_date' => 'date',
            'budget_min' => 'integer',
            'budget_max' => 'integer',
            'technician_latitude_at_request' => 'float',
            'technician_longitude_at_request' => 'float',
            'distance_km' => 'float',
            'client_rating' => 'integer',
            'responded_at' => 'datetime',
            'completed_at' => 'datetime',
            'paid_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'on_the_way_at' => 'datetime',
            'arrived_at' => 'datetime',
            'started_at' => 'datetime',
            'fundi_completed_at' => 'datetime',
            'customer_confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function assignedFundi(): BelongsTo
    {
        return $this->belongsTo(Technician::class, 'assigned_fundi_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(ServiceRequestCandidate::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function acceptedQuote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'accepted_quote_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ServiceRequestAttachment::class);
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }
}
