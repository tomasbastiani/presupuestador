<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope());

        static::creating(function ($model) {
            if (empty($model->company_id) && CompanyContext::id() !== null) {
                $model->company_id = CompanyContext::id();
            }
        });
    }

    public function initializeBelongsToCompany(): void
    {
        $this->mergeCasts(['company_id' => 'integer']);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
