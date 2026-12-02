<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteQuestion extends Model
{
    protected $fillable = ['quote_id', 'text', 'resolved'];

    protected $casts = ['resolved' => 'boolean'];

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}
