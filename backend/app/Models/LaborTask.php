<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPrices;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaborTask extends Model
{
    use BelongsToCompany, HasPrices;

    public const PRICE_TYPE = 'labor_task';

    protected $fillable = ['company_id', 'trade_id', 'code', 'name', 'unit', 'hours_per_unit', 'is_active'];

    protected $casts = ['hours_per_unit' => 'decimal:4', 'is_active' => 'boolean'];

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }
}
