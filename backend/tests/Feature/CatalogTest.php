<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private function workItem(int $companyId, string $code): WorkItem
    {
        return WorkItem::withoutGlobalScopes()->where('company_id', $companyId)->where('code', $code)->firstOrFail();
    }

    public function test_estimator_can_read_but_not_write_catalog(): void
    {
        $owner = $this->createCompany();
        $est = $this->createEstimator($owner->company);

        $this->actingAs($est)->getJson('/api/v1/work-items')->assertOk()->assertJsonCount(4, 'data');
        $this->actingAs($est)->getJson('/api/v1/materials')->assertOk();
        $this->actingAs($est)->postJson('/api/v1/trades', ['code' => 'x', 'name' => 'X', 'sequence' => 1, 'default_crew_size' => 1])->assertForbidden();
        $wi = $this->workItem($owner->company_id, 'pintura.latex_cielorraso');
        $this->actingAs($est)->putJson("/api/v1/work-items/{$wi->id}", [])->assertForbidden();
    }

    public function test_catalog_is_isolated_between_companies(): void
    {
        $a = $this->createCompany('A');
        $b = $this->createCompany('B');
        $wiA = $this->workItem($a->company_id, 'durlock.tabique_70');

        $this->actingAs($b)->getJson("/api/v1/work-items/{$wiA->id}")->assertNotFound();
        $this->actingAs($b)->postJson("/api/v1/work-items/{$wiA->id}/test", ['parameters' => ['largo' => 4]])->assertNotFound();
        $ids = collect($this->actingAs($b)->getJson('/api/v1/work-items')->json('data'))->pluck('id');
        $this->assertNotContains($wiA->id, $ids);
    }

    public function test_work_item_tester_returns_simulated_calculation(): void
    {
        $owner = $this->createCompany();
        $wi = $this->workItem($owner->company_id, 'durlock.tabique_70');

        $res = $this->actingAs($owner)->postJson("/api/v1/work-items/{$wi->id}/test", ['parameters' => ['largo' => '4', 'aislacion' => true]])->assertOk();
        $this->assertSame('10.4', $res->json('params.area'));
        $this->assertSame('2.6', $res->json('params.alto'));
        $this->assertSame('2', $res->json('params.caras'));
        $this->assertArrayHasKey('alto', $res->json('defaults_used'));
        $lines = collect($res->json('lines'));
        $this->assertSame('8.0000', $lines->firstWhere('description', 'Placa estándar 12,5 mm 1,20 × 2,40')['packs']);
        $this->assertNotNull($lines->firstWhere('description', 'Lana de vidrio 50 mm'));

        $this->actingAs($owner)->postJson("/api/v1/work-items/{$wi->id}/test", ['parameters' => []])
            ->assertStatus(422)->assertJsonValidationErrors(['parameters.largo']);
        $this->actingAs($owner)->postJson("/api/v1/work-items/{$wi->id}/test", ['parameters' => ['largo' => 4, 'caras' => 3]])
            ->assertStatus(422)->assertJsonValidationErrors(['parameters.caras']);
    }

    public function test_create_work_item_and_rules_with_formula_validation(): void
    {
        $owner = $this->createCompany();
        $tradeId = $this->workItem($owner->company_id, 'pintura.latex_cielorraso')->trade_id;

        $payload = [
            'trade_id' => $tradeId, 'code' => 'pintura.rejas', 'name' => 'Pintura de rejas', 'measure_unit' => 'ml',
            'quantity_formula' => 'largo * alto_inexistente', 'parameters' => [
                ['name' => 'largo', 'label' => 'Largo', 'type' => 'number', 'required' => true],
            ], 'keywords' => ['rejas'],
        ];
        $this->actingAs($owner)->postJson('/api/v1/work-items', $payload)->assertStatus(422)->assertJsonValidationErrors(['quantity_formula']);

        $payload['quantity_formula'] = 'largo';
        $id = $this->actingAs($owner)->postJson('/api/v1/work-items', $payload)->assertCreated()->json('id');
        $latex = Material::withoutGlobalScopes()->where('company_id', $owner->company_id)->where('code', 'pintura.latex_interior')->first();

        $this->actingAs($owner)->postJson("/api/v1/work-items/{$id}/rules", ['kind' => 'material', 'material_id' => $latex->id, 'formula' => 'system("x")'])
            ->assertStatus(422)->assertJsonValidationErrors(['formula']);
        $this->actingAs($owner)->postJson("/api/v1/work-items/{$id}/rules", ['kind' => 'material', 'material_id' => $latex->id, 'formula' => 'largo * 0.3', 'condition' => 'foo == 1'])
            ->assertStatus(422)->assertJsonValidationErrors(['condition']);
        $this->actingAs($owner)->postJson("/api/v1/work-items/{$id}/rules", ['kind' => 'material', 'material_id' => $latex->id, 'formula' => 'largo * 0.3', 'waste_pct' => 5])
            ->assertCreated();

        $res = $this->actingAs($owner)->postJson("/api/v1/work-items/{$id}/test", ['parameters' => ['largo' => 100]])->assertOk();
        $this->assertSame('31.5000', $res->json('lines.0.quantity'));
        $this->assertSame('2.0000', $res->json('lines.0.packs'));
    }

    public function test_formula_validate_endpoint(): void
    {
        $owner = $this->createCompany();
        $wi = $this->workItem($owner->company_id, 'pintura.latex_interior_paredes');

        $this->actingAs($owner)->postJson('/api/v1/formulas/validate', ['expression' => 'area * manos / rendimiento', 'work_item_id' => $wi->id])
            ->assertOk()->assertJsonPath('valid', true);
        $this->actingAs($owner)->postJson('/api/v1/formulas/validate', ['expression' => 'area * altura', 'work_item_id' => $wi->id])
            ->assertOk()->assertJsonPath('valid', false);
    }
}
