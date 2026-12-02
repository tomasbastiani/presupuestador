<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Price extends Model
{
    use BelongsToCompany;

    public const TYPES = ['material' => Material::class, 'labor_task' => LaborTask::class];

    public const SOURCES = ['seed_example', 'manual', 'import', 'bulk_adjust'];

    protected $fillable = ['company_id', 'priceable_type', 'priceable_id', 'price', 'valid_from', 'source', 'import_id', 'created_by'];

    protected $casts = ['price' => 'decimal:2', 'valid_from' => 'date:Y-m-d'];
}
