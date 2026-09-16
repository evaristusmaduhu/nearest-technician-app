<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'service_request_id',
    'uploaded_by_user_id',
    'uploaded_by_technician_id',
    'type',
    'path',
    'original_name',
    'mime_type',
    'size',
    'status',
])]
class ServiceRequestAttachment extends Model
{
    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function uploadedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function uploadedByTechnician(): BelongsTo
    {
        return $this->belongsTo(Technician::class, 'uploaded_by_technician_id');
    }
}
