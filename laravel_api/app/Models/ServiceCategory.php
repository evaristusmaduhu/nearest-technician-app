<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'name_sw',
    'description',
    'description_sw',
    'icon',
    'image',
    'status',
    'sort_order',
])]
class ServiceCategory extends Model
{
    public function subcategories(): HasMany
    {
        return $this->hasMany(ServiceSubcategory::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
