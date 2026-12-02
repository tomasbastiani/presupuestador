<?php

namespace Tests\Feature;

use App\Models\Quote;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuoteApiTest extends TestCase
{
    use RefreshDatabase;

    private function wiId(int $companyId, string $code): int
    {
        return WorkItem::withoutGlobalScopes()->where('company_id', $companyId)->where('code', $code)->value('id');
    }

    public function test_manual_quote_flow(): void
    {
        $owner = $this->createCompany('Manual SA');
        $est = $this->createEstimator($owner->company);
        $customer = $this->actingAs($est)->postJson('/api/v1/customers', ['name' => 'Cliente'])->json('id');

        $quote = $this->actingAs($est)->postJson('/api/v1/quotes', ['customer_id' => $customer, 'title' => 'Living'])->assertCreated()->json();
        $this->assertSame('P-'.now()->year.'-0001', $quote['number']);
        $this->assertSame('draft', $quote['status']);
        $this->assertSame('30.00', $quote['margin_pct']);
        $this->assertSame(now()->addDays(7)->toDateString(), $quote['valid_until']);

        $second = $this->actingAs($est)->postJson('/api/v1/quotes', [])->json('number');
        $this->assertSame('P-'.now()->year.'-0002', $second);

        $id = $quote['id'];
        $res = $this->actingAs($est)->postJson("/api/v1/quotes/{$id}/items", [
            'work_item_id' => $this->wiId($owner->company_id, 'durlock.tabique_70'), 'parameters' => ['largo' => '4', 'aislacion' => true],
        ])->assertCreated();
        $this->assertSame('845141.44', $res->json('total'));
        $this->assertCount(1, $res->json('schedule'));
        $itemId = $res->json('items.0.id');

        // Parámetro inválido → 422
        $this->actingAs($est)->putJson("/api/v1/quotes/{$id}/items/{$itemId}", ['parameters' => ['caras' => 5]])
            ->assertStatus(422)->assertJsonValidationErrors(['parameters.caras']);
        $this->actingAs($est)->postJson("/api/v1/quotes/{$id}/items", ['work_item_id' => $this->wiId($owner->company_id, 'durlock.tabique_70'), 'parameters' => []])
            ->assertStatus(422);

        // Edición de parámetros recalcula
        $res = $this->actingAs($est)->putJson("/api/v1/quotes/{$id}/items/{$itemId}", ['parameters' => ['aislacion' => false]])->assertOk();
        $this->assertSame('293800.00', $res->json('subtotal_materials'));

        // Override con motivo obligatorio
        $lineId = collect($res->json('items.0.lines'))->firstWhere('description', 'Montante 70 mm × 2,60 m')['id'];
        $this->actingAs($est)->patchJson("/api/v1/quote-lines/{$lineId}", ['packs' => 12])->assertStatus(422);
        $res = $this->actingAs($est)->patchJson("/api/v1/quote-lines/{$lineId}", ['packs' => 12, 'override_reason' => 'Refuerzo para mueble'])->assertOk();
        $this->assertSame('301600.00', $res->json('subtotal_materials'));
        $this->actingAs($est)->deleteJson("/api/v1/quote-lines/{$lineId}")->assertOk()->assertJsonPath('subtotal_materials', '293800.00');

        // Línea manual
        $res = $this->actingAs($est)->postJson("/api/v1/quotes/{$id}/items/{$itemId}/lines", ['description' => 'Flete', 'quantity' => 1, 'unit_price' => 30000])->assertCreated();
        $this->assertSame('30000.00', $res->json('subtotal_other'));

        // Margen e IVA editables por presupuesto
        $res = $this->actingAs($est)->putJson("/api/v1/quotes/{$id}", ['margin_pct' => 20, 'iva_pct' => 10.5])->assertOk();
        $this->assertSame('20.00', $res->json('margin_pct'));

        // Listado y filtros
        $this->actingAs($est)->getJson('/api/v1/quotes?q=Living')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($est)->getJson('/api/v1/quotes?status=sent')->assertOk()->assertJsonCount(0, 'data');

        // Borrar partida
        $this->actingAs($est)->deleteJson("/api/v1/quotes/{$id}/items/{$itemId}")->assertOk()->assertJsonPath('total', '0.00');
    }

    public function test_quotes_are_isolated_between_companies(): void
    {
        $a = $this->createCompany('A');
        $b = $this->createCompany('B');
        $id = $this->actingAs($a)->postJson('/api/v1/quotes', [])->json('id');
        $res = $this->actingAs($a)->postJson("/api/v1/quotes/{$id}/items", ['work_item_id' => $this->wiId($a->company_id, 'pintura.latex_cielorraso'), 'parameters' => ['area' => 20]]);
        $lineId = $res->json('items.0.lines.0.id');
        $itemId = $res->json('items.0.id');

        $this->actingAs($b)->getJson("/api/v1/quotes/{$id}")->assertNotFound();
        $this->actingAs($b)->postJson("/api/v1/quotes/{$id}/recalculate")->assertNotFound();
        $this->actingAs($b)->patchJson("/api/v1/quote-lines/{$lineId}", ['packs' => 9, 'override_reason' => 'x'])->assertNotFound();
        $this->actingAs($b)->getJson('/api/v1/quotes')->assertJsonCount(0, 'data');

        // B no puede usar partidas de A
        $idB = $this->actingAs($b)->postJson('/api/v1/quotes', [])->json('id');
        $this->actingAs($b)->postJson("/api/v1/quotes/{$idB}/items", ['work_item_id' => $this->wiId($a->company_id, 'pintura.latex_cielorraso'), 'parameters' => ['area' => 20]])
            ->assertStatus(422);
        // Ni mezclar ítems de otro presupuesto
        $this->actingAs($b)->putJson("/api/v1/quotes/{$idB}/items/{$itemId}", ['notes' => 'x'])->assertNotFound();

        // Numeración independiente por empresa
        $this->assertSame('P-'.now()->year.'-0001', Quote::withoutGlobalScopes()->find($idB)->number);
    }

    public function test_only_drafts_are_editable(): void
    {
        $owner = $this->createCompany();
        $id = $this->actingAs($owner)->postJson('/api/v1/quotes', [])->json('id');
        Quote::withoutGlobalScopes()->find($id)->update(['status' => 'sent']);
        $this->actingAs($owner)->putJson("/api/v1/quotes/{$id}", ['margin_pct' => 10])->assertForbidden();
        $this->actingAs($owner)->postJson("/api/v1/quotes/{$id}/items", ['description' => 'x'])->assertForbidden();
    }
}
