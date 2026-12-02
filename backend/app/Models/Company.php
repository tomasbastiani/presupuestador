<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $fillable = [
        'name', 'slug', 'cuit', 'address', 'phone', 'email', 'logo_path', 'primary_color', 'currency',
        'default_margin_pct', 'iva_pct', 'prices_include_iva', 'quote_validity_days', 'stale_price_days',
        'work_hours_per_day', 'quote_number_prefix', 'payment_terms_text', 'general_conditions_text',
    ];

    protected $casts = [
        'default_margin_pct' => 'decimal:2',
        'iva_pct' => 'decimal:2',
        'work_hours_per_day' => 'decimal:2',
        'prices_include_iva' => 'boolean',
        'quote_validity_days' => 'integer',
        'stale_price_days' => 'integer',
    ];

    protected $appends = ['logo_url'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? url('/api/v1/company/logo?v='.substr(md5($this->logo_path), 0, 8)) : null;
    }
}
