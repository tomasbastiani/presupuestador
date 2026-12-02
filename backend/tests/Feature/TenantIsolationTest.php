<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_are_isolated_between_companies(): void
    {
        $a = $this->createCompany('Empresa A', false);
        $b = $this->createCompany('Empresa B', false);

        $id = $this->actingAs($a)->postJson('/api/v1/customers', ['name' => 'Cliente de A'])->assertCreated()->json('id');
        $this->actingAs($b)->postJson('/api/v1/customers', ['name' => 'Cliente de B'])->assertCreated();

        $this->actingAs($b)->getJson('/api/v1/customers')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Cliente de B');
        $this->actingAs($b)->getJson("/api/v1/customers/{$id}")->assertNotFound();
        $this->actingAs($b)->putJson("/api/v1/customers/{$id}", ['name' => 'hackeado'])->assertNotFound();
        $this->actingAs($b)->deleteJson("/api/v1/customers/{$id}")->assertNotFound();

        $this->assertSame('Cliente de A', Customer::withoutGlobalScopes()->find($id)->name);
    }

    public function test_users_are_isolated_between_companies(): void
    {
        $a = $this->createCompany('Empresa A', false);
        $b = $this->createCompany('Empresa B', false);

        $this->actingAs($b)->getJson('/api/v1/users')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($b)->getJson("/api/v1/users/{$a->id}")->assertNotFound();
        $this->assertSame(2, User::withoutGlobalScopes()->count());
    }

    public function test_company_id_cannot_be_injected_on_create(): void
    {
        $a = $this->createCompany('Empresa A', false);
        $b = $this->createCompany('Empresa B', false);

        $id = $this->actingAs($b)->postJson('/api/v1/customers', ['name' => 'X', 'company_id' => $a->company_id])->json('id');
        $this->assertSame($b->company_id, Customer::withoutGlobalScopes()->find($id)->company_id);
    }
}
