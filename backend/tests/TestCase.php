<?php

namespace Tests;

use App\Models\Company;
use App\Models\User;
use App\Services\CatalogInstaller;
use App\Services\CompanyRegistrar;
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        CompanyContext::clear();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        CompanyContext::clear();
        parent::tearDown();
    }

    /**
     * Crea una empresa con su owner y (opcionalmente) el catálogo de ejemplo.
     */
    protected function createCompany(string $name = 'Empresa Test', bool $catalog = true, string $email = null): User
    {
        $email ??= 'owner'.uniqid().'@test.test';

        return app(CompanyRegistrar::class)->register(['name' => $name], [
            'name' => 'Owner '.$name, 'email' => $email, 'password' => 'password',
        ], $catalog);
    }

    protected function createEstimator(Company $company): User
    {
        return User::create([
            'company_id' => $company->id, 'name' => 'Presupuestista', 'email' => 'est'.uniqid().'@test.test',
            'password' => bcrypt('password'), 'role' => User::ROLE_ESTIMATOR, 'is_active' => true,
        ]);
    }

    protected function installCatalog(Company $company, ?array $trades = null): void
    {
        app(CatalogInstaller::class)->install($company, $trades);
    }
}
