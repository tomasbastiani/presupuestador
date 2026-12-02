<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteUnrecognized extends Model
{
    protected $table = 'quote_unrecognized';

    protected $fillable = ['quote_id', 'text', 'reason', 'resolved'];

    protected $casts = ['resolved' => 'boolean'];

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}
