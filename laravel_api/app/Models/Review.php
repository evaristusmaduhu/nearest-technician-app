<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'service_request_id',
    'customer_id',
    'fundi_id',
    'rating',
    'comment',
    'professionalism_rating',
    'quality_rating',
    'punctuality_rating',
    'value_rating',
    'status',
])]
class Review extends Model
{
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'professionalism_rating' => 'integer',
            'quality_rating' => 'integer',
            'punctuality_rating' => 'integer',
            'value_rating' => 'integer',
        ];
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function fundi(): BelongsTo
    {
        return $this->belongsTo(Technician::class, 'fundi_id');
    }
}
