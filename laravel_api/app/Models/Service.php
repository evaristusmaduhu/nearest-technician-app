<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'service_category_id',
    'service_subcategory_id',
    'name',
    'name_sw',
    'description',
    'description_sw',
    'icon',
    'image',
    'pricing_mode',
    'fixed_price_amount',
    'currency',
    'status',
    'sort_order',
])]
class Service extends Model
{
    protected function casts(): array
    {
        return [
            'fixed_price_amount' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ServiceSubcategory::class, 'service_subcategory_id');
    }

    public function fundis(): BelongsToMany
    {
        return $this->belongsToMany(Technician::class, 'fundi_services')
            ->withPivot(['is_primary', 'status'])
            ->withTimestamps();
    }
}
