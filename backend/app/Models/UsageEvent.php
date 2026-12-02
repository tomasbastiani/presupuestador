<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Model;

class UsageEvent extends Model
{
    use BelongsToCompany;

    public const QUOTE_CREATED = 'QUOTE_CREATED';

    public const QUOTE_INTERPRETED = 'QUOTE_INTERPRETED';

    public const QUOTE_SENT = 'QUOTE_SENT';

    public const QUOTE_ACCEPTED = 'QUOTE_ACCEPTED';

    public const PRICES_UPDATED = 'PRICES_UPDATED';

    protected $fillable = ['company_id', 'user_id', 'type', 'payload'];

    protected $casts = ['payload' => 'array'];

    public static function record(string $type, array $payload = [], ?int $companyId = null): void
    {
        static::create([
            'company_id' => $companyId ?? CompanyContext::id(),
            'user_id' => auth()->id(),
            'type' => $type,
            'payload' => $payload,
        ]);
    }
}
