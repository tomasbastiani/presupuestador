<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CompanyRegistrar
{
    public const DEFAULT_PAYMENT_TERMS = '50 % de anticipo al aceptar el presupuesto y saldo contra finalización de obra.';

    public const DEFAULT_CONDITIONS = 'Los trabajos se realizan según lo descripto. Cualquier trabajo adicional se presupuesta por separado. Los materiales se cotizan según su presentación comercial.';

    public function __construct(private CatalogInstaller $catalog)
    {
    }

    /**
     * Crea la empresa, el usuario owner y una copia del catálogo de ejemplo.
     */
    public function register(array $companyData, array $ownerData, bool $installCatalog = true): User
    {
        return DB::transaction(function () use ($companyData, $ownerData, $installCatalog) {
            $company = Company::create(array_merge([
                'slug' => $this->uniqueSlug($companyData['name']),
                'payment_terms_text' => self::DEFAULT_PAYMENT_TERMS,
                'general_conditions_text' => self::DEFAULT_CONDITIONS,
            ], $companyData));

            $user = User::create([
                'company_id' => $company->id,
                'name' => $ownerData['name'],
                'email' => strtolower($ownerData['email']),
                'password' => Hash::make($ownerData['password']),
                'role' => User::ROLE_OWNER,
                'is_active' => true,
            ]);

            if ($installCatalog) {
                $this->catalog->install($company, null, $user->id);
            }

            return $user;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'empresa';
        $slug = $base;
        $i = 2;
        while (Company::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
