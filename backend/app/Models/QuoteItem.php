<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuoteItem extends Model
{
    protected $fillable = ['quote_id', 'work_item_id', 'description', 'parameters', 'quantity', 'unit', 'sort_order', 'notes'];

    protected $casts = ['parameters' => 'array', 'quantity' => 'decimal:4', 'sort_order' => 'integer'];

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class)->withoutGlobalScopes();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->orderBy('sort_order')->orderBy('id');
    }
}
