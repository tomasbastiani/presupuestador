<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPrices;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Material extends Model
{
    use BelongsToCompany, HasPrices;

    public const PRICE_TYPE = 'material';

    protected $fillable = ['company_id', 'trade_id', 'code', 'name', 'unit', 'pack_size', 'pack_label', 'is_active'];

    protected $casts = ['pack_size' => 'decimal:4', 'is_active' => 'boolean'];

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }
}
