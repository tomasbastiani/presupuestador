<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trade extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'code', 'name', 'sequence', 'default_crew_size', 'constants', 'is_active'];

    protected $casts = ['constants' => 'array', 'is_active' => 'boolean', 'sequence' => 'integer', 'default_crew_size' => 'integer'];

    public function workItems(): HasMany
    {
        return $this->hasMany(WorkItem::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(Material::class);
    }

    public function laborTasks(): HasMany
    {
        return $this->hasMany(LaborTask::class);
    }
}
