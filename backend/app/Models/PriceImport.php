<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceImport extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'user_id', 'file_path', 'status', 'valid_from', 'rows_total', 'rows_ok', 'rows_error', 'errors', 'rows'];

    protected $casts = ['errors' => 'array', 'rows' => 'array', 'valid_from' => 'date:Y-m-d'];

    public function prices(): HasMany
    {
        return $this->hasMany(Price::class, 'import_id');
    }
}
