<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkItem extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'trade_id', 'code', 'name', 'description_template', 'measure_unit', 'quantity_formula', 'parameters', 'keywords', 'is_active'];

    protected $casts = ['parameters' => 'array', 'keywords' => 'array', 'is_active' => 'boolean'];

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(ConsumptionRule::class)->orderBy('sort_order')->orderBy('id');
    }

    public function parameterDefinitions(): array
    {
        return $this->parameters ?? [];
    }
}
