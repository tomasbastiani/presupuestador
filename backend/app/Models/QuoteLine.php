<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteLine extends Model
{
    public const MATERIAL = 'material';

    public const LABOR = 'labor';

    public const OTHER = 'other';

    protected $fillable = [
        'quote_item_id', 'kind', 'consumption_rule_id', 'material_id', 'labor_task_id', 'description', 'unit',
        'quantity_raw', 'waste_pct', 'quantity', 'packs', 'hours', 'unit_price', 'price_valid_from',
        'price_is_stale', 'price_missing', 'subtotal', 'explanation', 'is_override', 'override_reason', 'sort_order',
    ];

    protected $casts = [
        'quantity_raw' => 'decimal:4',
        'waste_pct' => 'decimal:2',
        'quantity' => 'decimal:4',
        'packs' => 'decimal:4',
        'hours' => 'decimal:4',
        'unit_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'price_valid_from' => 'date:Y-m-d',
        'price_is_stale' => 'boolean',
        'price_missing' => 'boolean',
        'is_override' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(QuoteItem::class, 'quote_item_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withoutGlobalScopes();
    }

    public function laborTask(): BelongsTo
    {
        return $this->belongsTo(LaborTask::class)->withoutGlobalScopes();
    }
}
