<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use BelongsToCompany, HasApiTokens, Notifiable;

    public const ROLE_OWNER = 'owner';

    public const ROLE_ESTIMATOR = 'estimator';

    public const ROLES = [self::ROLE_OWNER, self::ROLE_ESTIMATOR];

    protected $fillable = ['company_id', 'name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['is_active' => 'boolean'];

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }
}
