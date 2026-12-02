<?php

namespace App\Models\Concerns;

use App\Models\Price;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasPrices
{
    public function prices(): HasMany
    {
        return $this->hasMany(Price::class, 'priceable_id')
            ->where('priceable_type', static::PRICE_TYPE)
            ->orderByDesc('valid_from')->orderByDesc('id');
    }
}
