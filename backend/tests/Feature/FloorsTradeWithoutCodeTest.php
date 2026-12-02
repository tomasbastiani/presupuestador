<?php

namespace Tests\Feature;

use App\Models\Trade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Etapa 9: el rubro Pisos se agrega SOLO con datos (database/data/catalog/20-pisos.json)
 * y funciona con el motor, el intérprete sin IA y el cronograma sin cambios de código.
 */
class FloorsTradeWithoutCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.driver' => 'fake']);
        $this->owner = $this->createCompany('Pisos SA');
    }

    public function test_floors_trade_is_optional_and_installed_by_command(): void
    {
        $this->assertFalse(Trade::withoutGlobalScopes()->where('company_id', $this->owner->company_id)->where('code', 'pisos')->exists());

        $this->artisan('catalog:install', ['trades' => ['pisos'], '--company' => $this->owner->company->slug])->assertSuccessful();
        $this->assertTrue(Trade::withoutGlobalScopes()->where('company_id', $this->owner->company_id)->where('code', 'pisos')->exists());
        $this->artisan('catalog:install', ['trades' => ['inexistente']])->assertFailed();
    }

    public function test_quote_30_m2_floor_with_skirting(): void
    {
        $this->artisan('catalog:install', ['trades' => ['pisos'], '--company' => $this->owner->company->slug])->assertSuccessful();

        $q = $this->actingAs($this->owner)->postJson('/api/v1/quotes/interpret', ['text' => 'Colocar porcellanato en piso de 30 m2 con zócalo de 22 ml.'])
            ->assertCreated()->json();

        $this->assertSame(['pisos.ceramico', 'pisos.zocalo'], collect($q['items'])->pluck('work_item.code')->all());
        $this->assertSame('30', $q['items'][0]['parameters']['area']);
        $this->assertSame('22', $q['items'][1]['parameters']['perimetro']);

        $lines = collect($q['items'])->flatMap(fn ($i) => $i['lines'])->keyBy('description');
        $this->assertSame('22.9166', $lines['Porcellanato / cerámico']['quantity']);   // 30 / 1,44 = 20,83 + 10 %
        $this->assertSame('23.0000', $lines['Porcellanato / cerámico']['packs']);
        $this->assertSame('644000.00', $lines['Porcellanato / cerámico']['subtotal']);
        $this->assertSame('5.0000', $lines['Adhesivo cementicio']['packs']);           // 150 kg ÷ 30
        $this->assertSame('2.0000', $lines['Pastina']['packs']);                       // 9 kg ÷ 5
        $this->assertSame('24.0000', $lines['Zócalo cerámico']['packs']);              // 22 + 5 % = 23,1 → 24
        $this->assertSame('15.0000', $lines['Colocación de piso cerámico / porcellanato']['hours']);
        $this->assertSame('3.3000', $lines['Colocación de zócalo']['hours']);

        $this->assertSame('787500.00', $q['subtotal_materials']);
        $this->assertSame('325000.00', $q['subtotal_labor']);
        $this->assertSame('1446250.00', $q['net_total']);
        $this->assertSame('1749962.50', $q['total']);
        $this->assertSame(2, $q['estimated_days']); // 18,3 h ÷ (2 × 8)
    }

    public function test_floors_run_between_drywall_and_paint_in_schedule(): void
    {
        $this->artisan('catalog:install', ['trades' => ['pisos'], '--company' => $this->owner->company->slug])->assertSuccessful();

        $q = $this->actingAs($this->owner)->postJson('/api/v1/quotes/interpret', [
            'text' => 'Pintar paredes de 40 m2. Colocar porcellanato en piso de 30 m2 con zócalo de 22 ml. Tabique de durlock de 4 m de largo.',
        ])->assertCreated()->json();

        $this->assertSame(['durlock', 'pisos', 'pintura'], array_column($q['schedule'], 'trade_code'));
        $this->assertSame([1, 2, 4], array_column($q['schedule'], 'start_day'));
    }
}
