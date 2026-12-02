<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'email', 'phone', 'address', 'cuit', 'notes'];

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }
}
