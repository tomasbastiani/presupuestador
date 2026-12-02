<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteAssumption extends Model
{
    protected $fillable = ['quote_id', 'quote_item_id', 'parameter', 'value', 'text', 'source', 'status', 'confidence', 'show_in_pdf'];

    protected $casts = ['confidence' => 'decimal:3', 'show_in_pdf' => 'boolean'];

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(QuoteItem::class, 'quote_item_id');
    }
}
