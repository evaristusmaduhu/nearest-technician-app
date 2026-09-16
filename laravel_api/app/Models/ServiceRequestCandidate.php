<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'service_request_id',
    'fundi_id',
    'distance_km',
    'rank',
    'status',
    'notified_at',
    'responded_at',
])]
class ServiceRequestCandidate extends Model
{
    protected function casts(): array
    {
        return [
            'distance_km' => 'float',
            'rank' => 'integer',
            'notified_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function fundi(): BelongsTo
    {
        return $this->belongsTo(Technician::class, 'fundi_id');
    }
}
