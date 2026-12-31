<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'fundi_id',
    'reference',
    'provider',
    'provider_transaction_id',
    'purpose',
    'payable_type',
    'payable_id',
    'amount',
    'currency',
    'status',
    'provider_response',
    'paid_at',
    'idempotency_key',
    'request_fingerprint',
])]
class Payment extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'provider_response' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fundi(): BelongsTo
    {
        return $this->belongsTo(Technician::class, 'fundi_id');
    }
}
