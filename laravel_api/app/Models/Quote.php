<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'service_request_id',
    'fundi_id',
    'labor_amount',
    'materials_amount',
    'transport_amount',
    'other_amount',
    'total_amount',
    'currency',
    'description',
    'estimated_duration',
    'valid_until',
    'status',
    'accepted_at',
])]
class Quote extends Model
{
    protected function casts(): array
    {
        return [
            'labor_amount' => 'integer',
            'materials_amount' => 'integer',
            'transport_amount' => 'integer',
            'other_amount' => 'integer',
            'total_amount' => 'integer',
            'valid_until' => 'datetime',
            'accepted_at' => 'datetime',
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
