<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Quote extends Model
{
    use BelongsToCompany;

    public const DRAFT = 'draft';

    public const SENT = 'sent';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const EXPIRED = 'expired';

    public const STATUSES = [self::DRAFT, self::SENT, self::ACCEPTED, self::REJECTED, self::EXPIRED];

    protected $fillable = [
        'company_id', 'customer_id', 'number', 'title', 'status', 'version', 'parent_quote_id', 'source_text',
        'source_pdf_path', 'price_date', 'valid_until', 'margin_pct', 'iva_pct', 'subtotal_materials',
        'subtotal_labor', 'subtotal_other', 'cost_total', 'margin_amount', 'net_total', 'iva_amount', 'total',
        'labor_hours_total', 'estimated_days', 'pdf_detail_level', 'technical_notes', 'created_by',
        'assigned_user_id', 'sent_at', 'decided_at', 'ai_driver', 'ai_tokens_in', 'ai_tokens_out', 'ai_cost_usd',
        'generated_pdf_path',
    ];

    protected $casts = [
        'price_date' => 'date:Y-m-d',
        'valid_until' => 'date:Y-m-d',
        'sent_at' => 'datetime',
        'decided_at' => 'datetime',
        'margin_pct' => 'decimal:2',
        'iva_pct' => 'decimal:2',
        'subtotal_materials' => 'decimal:2',
        'subtotal_labor' => 'decimal:2',
        'subtotal_other' => 'decimal:2',
        'cost_total' => 'decimal:2',
        'margin_amount' => 'decimal:2',
        'net_total' => 'decimal:2',
        'iva_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'labor_hours_total' => 'decimal:4',
        'estimated_days' => 'integer',
        'version' => 'integer',
        'ai_cost_usd' => 'decimal:6',
        'ai_tokens_in' => 'integer',
        'customer_id' => 'integer',
        'parent_quote_id' => 'integer',
        'created_by' => 'integer',
        'assigned_user_id' => 'integer',
        'ai_tokens_out' => 'integer',
    ];

    protected $hidden = ['source_pdf_path', 'generated_pdf_path'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'parent_quote_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function lines(): HasManyThrough
    {
        return $this->hasManyThrough(QuoteLine::class, QuoteItem::class);
    }

    public function assumptions(): HasMany
    {
        return $this->hasMany(QuoteAssumption::class)->orderBy('id');
    }

    public function unrecognized(): HasMany
    {
        return $this->hasMany(QuoteUnrecognized::class)->orderBy('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuoteQuestion::class)->orderBy('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(QuoteStatusHistory::class)->orderBy('id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(QuoteNote::class)->orderByDesc('id');
    }

    public function isEditable(): bool
    {
        return $this->status === self::DRAFT;
    }
}
