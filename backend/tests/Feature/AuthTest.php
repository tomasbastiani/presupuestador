<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Trade;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_company_owner_and_example_catalog(): void
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'company_name' => 'Pinturas Norte', 'name' => 'Ana', 'email' => 'ana@test.test',
            'password' => 'secreto123', 'password_confirmation' => 'secreto123',
        ]);

        $res->assertCreated()->assertJsonStructure(['token', 'user' => ['id', 'role'], 'company' => ['id', 'name']]);
        $this->assertSame('owner', $res->json('user.role'));
        $company = Company::where('name', 'Pinturas Norte')->firstOrFail();
        $this->assertEquals('30.00', $company->default_margin_pct);
        $this->assertSame(2, Trade::withoutGlobalScopes()->where('company_id', $company->id)->count());
        $this->assertTrue(WorkItem::withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'durlock.tabique_70')->exists());
    }

    public function test_register_validates_input(): void
    {
        $this->postJson('/api/v1/auth/register', ['email' => 'no-es-mail'])
            ->assertStatus(422)->assertJsonValidationErrors(['company_name', 'name', 'email', 'password']);
    }

    public function test_login_me_and_logout(): void
    {
        $user = $this->createCompany('Login SA', false, 'login@test.test');

        $this->postJson('/api/v1/auth/login', ['email' => 'login@test.test', 'password' => 'mala'])->assertStatus(422);

        $token = $this->postJson('/api/v1/auth/login', ['email' => 'login@test.test', 'password' => 'password'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = $this->createCompany('Inactiva', false, 'inactivo@test.test');
        $user->update(['is_active' => false]);
        $this->postJson('/api/v1/auth/login', ['email' => 'inactivo@test.test', 'password' => 'password'])->assertStatus(422);
    }

    public function test_estimator_cannot_access_owner_endpoints(): void
    {
        $owner = $this->createCompany('Roles SA', false);
        $estimator = $this->createEstimator($owner->company);

        $this->actingAs($estimator)->getJson('/api/v1/company')->assertForbidden();
        $this->actingAs($estimator)->getJson('/api/v1/users')->assertForbidden();
        $this->actingAs($estimator)->getJson('/api/v1/customers')->assertOk();
        $this->actingAs($owner)->getJson('/api/v1/company')->assertOk()->assertJsonPath('name', 'Roles SA');
    }

    public function test_owner_manages_users_and_company_settings(): void
    {
        $owner = $this->createCompany('Config SA', false);

        $this->actingAs($owner)->postJson('/api/v1/users', [
            'name' => 'Juan', 'email' => 'juan@test.test', 'password' => 'password1', 'role' => 'estimator',
        ])->assertCreated();
        $this->assertSame(User::ROLE_ESTIMATOR, User::where('email', 'juan@test.test')->first()->role);

        $this->actingAs($owner)->putJson('/api/v1/company', ['default_margin_pct' => 35, 'iva_pct' => 10.5, 'quote_validity_days' => 15])
            ->assertOk()->assertJsonPath('default_margin_pct', '35.00')->assertJsonPath('iva_pct', '10.50');
    }
}
