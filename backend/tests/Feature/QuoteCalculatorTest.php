<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\Price;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\Calculation\QuoteCalculator;
use App\Services\Quotes\QuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cálculos de los pedidos de ejemplo (SPEC §8.4) verificados número por número
 * con los precios de ejemplo del seed (database/data/catalog/*.json).
 */
class QuoteCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createCompany('Reformas Test');
    }

    private function wi(string $code): WorkItem
    {
        return WorkItem::withoutGlobalScopes()->where('company_id', $this->owner->company_id)->where('code', $code)->firstOrFail();
    }

    private function quote(array $items): Quote
    {
        $service = app(QuoteService::class);
        $quote = $service->create($this->owner->company, $this->owner);
        foreach ($items as [$code, $params]) {
            $service->addWorkItem($quote, $this->wi($code), $params);
        }

        return $quote->fresh(['items.lines']);
    }

    /** @return array<string, QuoteLine> líneas de una partida por descripción */
    private function lines(Quote $quote, int $index): array
    {
        return $quote->items[$index]->lines->keyBy('description')->all();
    }

    private function assertLine(QuoteLine $l, string $qty, ?string $packs, string $unitPrice, string $subtotal, ?string $hours = null): void
    {
        $this->assertSame($qty, (string) $l->quantity, "Cantidad de {$l->description}");
        $this->assertSame($packs, $l->packs === null ? null : (string) $l->packs, "Presentaciones de {$l->description}");
        $this->assertSame($unitPrice, (string) $l->unit_price, "Precio de {$l->description}");
        $this->assertSame($subtotal, (string) $l->subtotal, "Subtotal de {$l->description}");
        if ($hours !== null) {
            $this->assertSame($hours, (string) $l->hours, "Horas de {$l->description}");
        }
    }

    private function assertTotals(Quote $q, array $expected): void
    {
        foreach ($expected as $field => $value) {
            $this->assertSame($value, (string) $q->{$field}, "Total {$field}");
        }
    }

    public function test_example_1_department_walls_and_ceilings(): void
    {
        $q = $this->quote([
            ['pintura.latex_interior_paredes', ['area' => '162.5', 'manos' => 2]],
            ['pintura.latex_cielorraso', ['area' => '65', 'manos' => 2]],
        ]);

        $walls = $this->lines($q, 0);
        $this->assertSame('162.5', $q->items[0]->parameters['area']);
        $this->assertSame('10', $q->items[0]->parameters['rendimiento']);
        $this->assertTrue($q->items[0]->parameters['fijador']);
        $this->assertFalse($q->items[0]->parameters['enduido']);
        $this->assertLine($walls['Látex interior'], '34.1250', '2.0000', '96000.00', '192000.00');
        $this->assertSame('32.5000', (string) $walls['Látex interior']->quantity_raw);
        $this->assertLine($walls['Fijador sellador'], '13.5417', '1.0000', '58000.00', '58000.00');
        $this->assertLine($walls['Lija al agua'], '11.0000', '11.0000', '950.00', '10450.00');
        $this->assertLine($walls['Cinta de papel'], '5.0000', '5.0000', '2600.00', '13000.00');
        $this->assertLine($walls['Preparación de superficies'], '162.5000', null, '3100.00', '503750.00', '24.3750');
        $this->assertLine($walls['Pintura de paredes (por mano)'], '325.0000', null, '2600.00', '845000.00', '26.0000');
        $this->assertArrayNotHasKey('Enduido plástico interior', $walls);
        $this->assertSame(
            '162,5 m² × 2 manos ÷ 10 m²/L = 32,5 L + 5 % desperdicio = 34,13 L → 2 × lata 20 L',
            $walls['Látex interior']->explanation
        );

        $ceiling = $this->lines($q, 1);
        $this->assertLine($ceiling['Látex para cielorrasos'], '15.1666', '1.0000', '84000.00', '84000.00');
        $this->assertLine($ceiling['Fijador sellador'], '5.4167', '1.0000', '58000.00', '58000.00');
        $this->assertLine($ceiling['Preparación de superficies'], '65.0000', null, '3100.00', '201500.00', '9.7500');
        $this->assertLine($ceiling['Pintura de cielorraso (por mano)'], '130.0000', null, '3300.00', '429000.00', '14.3000');

        $this->assertTotals($q->fresh(), [
            'subtotal_materials' => '415450.00',
            'subtotal_labor' => '1979250.00',
            'subtotal_other' => '0.00',
            'cost_total' => '2394700.00',
            'margin_amount' => '718410.00',
            'net_total' => '3113110.00',
            'iva_amount' => '653753.10',
            'total' => '3766863.10',
            'labor_hours_total' => '74.4250',
            'estimated_days' => '5',
        ]);
    }

    public function test_example_2_partition_with_insulation(): void
    {
        $q = $this->quote([['durlock.tabique_70', ['largo' => '4', 'alto' => '2,60', 'caras' => 2, 'aislacion' => true]]]);
        $l = $this->lines($q, 0);

        $this->assertSame('10.4', $q->items[0]->parameters['area']);
        $this->assertSame('10.4000', (string) $q->items[0]->quantity);
        $this->assertLine($l['Placa estándar 12,5 mm 1,20 × 2,40'], '7.9444', '8.0000', '14500.00', '116000.00');
        $this->assertLine($l['Montante 70 mm × 2,60 m'], '11.0000', '11.0000', '7800.00', '85800.00');
        $this->assertLine($l['Solera 70 mm × 2,60 m'], '4.0000', '4.0000', '6300.00', '25200.00');
        $this->assertLine($l['Tornillo T1 (perfil-perfil)'], '44.0000', '1.0000', '4200.00', '4200.00');
        $this->assertLine($l['Tornillo T2 (placa-perfil)'], '520.0000', '1.0000', '15500.00', '15500.00');
        $this->assertLine($l['Masilla lista para usar'], '18.7200', '1.0000', '43000.00', '43000.00');
        $this->assertLine($l['Cinta de papel microperforada'], '33.2800', '1.0000', '4100.00', '4100.00');
        $this->assertLine($l['Lana de vidrio 50 mm'], '0.5778', '1.0000', '49000.00', '49000.00');
        $this->assertLine($l['Estructura y emplacado de tabique'], '10.4000', null, '9500.00', '98800.00', '4.6800');
        $this->assertLine($l['Tomado de juntas y masillado'], '20.8000', null, '4600.00', '95680.00', '4.1600');

        $this->assertTotals($q->fresh(), [
            'subtotal_materials' => '342800.00',
            'subtotal_labor' => '194480.00',
            'cost_total' => '537280.00',
            'margin_amount' => '161184.00',
            'net_total' => '698464.00',
            'iva_amount' => '146677.44',
            'total' => '845141.44',
            'labor_hours_total' => '8.8400',
            'estimated_days' => '1',
        ]);
    }

    public function test_example_3_durlock_ceiling_and_paint(): void
    {
        $q = $this->quote([
            ['durlock.cielorraso', ['largo' => 5, 'ancho' => 4]],
            ['pintura.latex_cielorraso', ['area' => 20, 'manos' => 2]],
        ]);
        $d = $this->lines($q, 0);
        $this->assertSame('20', $q->items[0]->parameters['area']);
        $this->assertLine($d['Placa estándar 12,5 mm 1,20 × 2,40'], '7.6388', '8.0000', '14500.00', '116000.00');
        $this->assertLine($d['Solera perimetral / perfil omega para cielorraso'], '24.0000', '24.0000', '5600.00', '134400.00');
        $this->assertLine($d['Tornillo T1 (perfil-perfil)'], '200.0000', '2.0000', '4200.00', '8400.00');
        $this->assertLine($d['Tornillo T2 (placa-perfil)'], '500.0000', '1.0000', '15500.00', '15500.00');
        $this->assertLine($d['Masilla lista para usar'], '18.0000', '1.0000', '43000.00', '43000.00');
        $this->assertLine($d['Cinta de papel microperforada'], '32.0000', '1.0000', '4100.00', '4100.00');
        $this->assertLine($d['Cielorraso armado y emplacado'], '20.0000', null, '12500.00', '250000.00', '12.0000');
        $this->assertLine($d['Tomado de juntas y masillado'], '20.0000', null, '4600.00', '92000.00', '4.0000');

        $p = $this->lines($q, 1);
        $this->assertLine($p['Látex para cielorrasos'], '4.6666', '1.0000', '84000.00', '84000.00');
        $this->assertLine($p['Fijador sellador'], '1.6667', '1.0000', '58000.00', '58000.00');
        $this->assertLine($p['Preparación de superficies'], '20.0000', null, '3100.00', '62000.00', '3.0000');
        $this->assertLine($p['Pintura de cielorraso (por mano)'], '40.0000', null, '3300.00', '132000.00', '4.4000');

        $this->assertTotals($q->fresh(), [
            'subtotal_materials' => '463400.00',
            'subtotal_labor' => '536000.00',
            'cost_total' => '999400.00',
            'margin_amount' => '299820.00',
            'net_total' => '1299220.00',
            'iva_amount' => '272836.20',
            'total' => '1572056.20',
            'estimated_days' => '2',
        ]);

        // Cronograma: Durlock primero (sequence 10), después Pintura (30)
        $schedule = app(QuoteCalculator::class)->schedule($q->fresh());
        $this->assertSame(['durlock', 'pintura'], array_column($schedule['entries'], 'trade_code'));
        $this->assertSame([1, 2], array_column($schedule['entries'], 'start_day'));
        $this->assertSame([1, 2], array_column($schedule['entries'], 'end_day'));
        $this->assertSame('Construcción en seco (Durlock): día 1 · Pintura: día 2', \App\Services\Calculation\ScheduleEstimator::summary($schedule['entries']));
    }

    public function test_example_4_office_walls_with_full_putty(): void
    {
        $q = $this->quote([['pintura.latex_interior_paredes', ['area' => 40, 'enduido' => true]]]);
        $l = $this->lines($q, 0);
        $this->assertSame('2', $q->items[0]->parameters['manos']);
        $this->assertLine($l['Látex interior'], '8.4000', '1.0000', '96000.00', '96000.00');
        $this->assertLine($l['Fijador sellador'], '3.3333', '1.0000', '58000.00', '58000.00');
        $this->assertLine($l['Enduido plástico interior'], '20.0000', '1.0000', '39000.00', '39000.00');
        $this->assertLine($l['Lija al agua'], '3.0000', '3.0000', '950.00', '2850.00');
        $this->assertLine($l['Cinta de papel'], '1.0000', '1.0000', '2600.00', '2600.00');
        $this->assertLine($l['Preparación de superficies'], '40.0000', null, '3100.00', '124000.00', '6.0000');
        $this->assertLine($l['Pintura de paredes (por mano)'], '80.0000', null, '2600.00', '208000.00', '6.4000');

        $this->assertTotals($q->fresh(), [
            'subtotal_materials' => '198450.00',
            'subtotal_labor' => '332000.00',
            'cost_total' => '530450.00',
            'margin_amount' => '159135.00',
            'net_total' => '689585.00',
            'iva_amount' => '144812.85',
            'total' => '834397.85',
            'estimated_days' => '1',
        ]);

        // Supuesto por default: manos = 2
        $texts = $q->assumptions()->pluck('text')->all();
        $this->assertContains('Pintura látex interior en paredes: Se usó el valor por defecto de cantidad de manos: 2.', $texts);
    }

    public function test_conditions_toggle_lines(): void
    {
        $q = $this->quote([['durlock.tabique_70', ['largo' => 4]]]);
        $this->assertArrayNotHasKey('Lana de vidrio 50 mm', $this->lines($q, 0));
        $this->assertSame('2.6', $q->items[0]->parameters['alto']);
        $this->assertSame('2', $q->items[0]->parameters['caras']);

        app(QuoteService::class)->updateItem($q, $q->items[0], ['parameters' => ['aislacion' => true, 'caras' => 1]]);
        $q = $q->fresh(['items.lines']);
        $l = $this->lines($q, 0);
        $this->assertArrayHasKey('Lana de vidrio 50 mm', $l);
        $this->assertSame('4.0000', (string) $l['Placa estándar 12,5 mm 1,20 × 2,40']->packs); // 10,4/2,88 = 3,61 × 1,1 = 3,97 → 4

        app(QuoteService::class)->updateItem($q, $q->items[0], ['parameters' => ['aislacion' => false]]);
        $this->assertArrayNotHasKey('Lana de vidrio 50 mm', $this->lines($q->fresh(['items.lines']), 0));
    }

    public function test_recalculation_is_idempotent(): void
    {
        $q = $this->quote([
            ['pintura.latex_interior_paredes', ['area' => '162.5']],
            ['durlock.tabique_70', ['largo' => 4, 'aislacion' => true]],
        ]);
        $calc = app(QuoteCalculator::class);
        $calc->recalculate($q);
        $snapshot = fn () => [
            Quote::withoutGlobalScopes()->find($q->id)->only(['subtotal_materials', 'subtotal_labor', 'cost_total', 'margin_amount', 'net_total', 'iva_amount', 'total', 'labor_hours_total', 'estimated_days']),
            QuoteLine::whereIn('quote_item_id', $q->items->pluck('id'))->orderBy('id')->get()->map->only(['id', 'quantity', 'packs', 'hours', 'unit_price', 'subtotal', 'explanation'])->all(),
        ];
        $first = $snapshot();
        $calc->recalculate($q);
        $this->assertSame($first, $snapshot());
    }

    public function test_overrides_survive_recalculation_and_can_be_reverted(): void
    {
        $q = $this->quote([['pintura.latex_interior_paredes', ['area' => '162.5']]]);
        $latex = $this->lines($q, 0)['Látex interior'];
        $service = app(QuoteService::class);

        $service->overrideLine($q, $latex, ['packs' => 3, 'unit_price' => '90000', 'override_reason' => 'El cliente pide una lata de reserva']);
        app(QuoteCalculator::class)->recalculate($q);
        $line = $latex->fresh();
        $this->assertTrue($line->is_override);
        $this->assertSame('3.0000', (string) $line->packs);
        $this->assertSame('270000.00', (string) $line->subtotal);
        $this->assertStringContainsString('editada manualmente', $line->explanation);
        $this->assertSame('351450.00', (string) $q->fresh()->subtotal_materials); // 273450 - 192000 + 270000

        $service->revertLine($q->fresh(), $line);
        $line = $latex->fresh();
        $this->assertFalse($line->is_override);
        $this->assertSame('2.0000', (string) $line->packs);
        $this->assertSame('192000.00', (string) $line->subtotal);
        $this->assertSame('273450.00', (string) $q->fresh()->subtotal_materials);
    }

    public function test_labor_override_updates_hours(): void
    {
        $q = $this->quote([['pintura.latex_interior_paredes', ['area' => '100']]]);
        $mo = $this->lines($q, 0)['Pintura de paredes (por mano)'];
        app(QuoteService::class)->overrideLine($q, $mo, ['quantity' => 250, 'override_reason' => 'Tres manos en un sector']);
        $mo = $mo->fresh();
        $this->assertSame('20.0000', (string) $mo->hours);
        $this->assertSame('650000.00', (string) $mo->subtotal);
    }

    public function test_other_lines_and_manual_items_are_summed(): void
    {
        $q = $this->quote([['pintura.latex_interior_paredes', ['area' => 40, 'enduido' => true]]]);
        $service = app(QuoteService::class);
        $service->addOtherLine($q, $q->items[0], ['description' => 'Flete', 'quantity' => 1, 'unit_price' => '25000.50']);
        $manual = $service->addManualItem($q, ['description' => 'Retiro de escombros', 'quantity' => 1, 'unit' => 'u']);
        $service->addOtherLine($q, $manual, ['description' => 'Volquete', 'quantity' => 2, 'unit_price' => 45000]);

        $q = $q->fresh();
        $this->assertSame('115000.50', (string) $q->subtotal_other);
        $this->assertSame('645450.50', (string) $q->cost_total); // 530450 + 115000,50
        $this->assertSame('193635.15', (string) $q->margin_amount);
        $this->assertSame('839085.65', (string) $q->net_total);
        $this->assertSame('176207.99', (string) $q->iva_amount); // 176207,9865 → half up
        $this->assertSame('1015293.64', (string) $q->total);

        app(QuoteCalculator::class)->recalculate($q);
        $this->assertSame('115000.50', (string) $q->fresh()->subtotal_other);
    }

    public function test_missing_price_line_gets_alert_and_zero_price(): void
    {
        $latex = Material::withoutGlobalScopes()->where('company_id', $this->owner->company_id)->where('code', 'pintura.latex_interior')->first();
        Price::withoutGlobalScopes()->where('priceable_type', 'material')->where('priceable_id', $latex->id)->delete();

        $q = $this->quote([['pintura.latex_interior_paredes', ['area' => 40]]]);
        $line = $this->lines($q, 0)['Látex interior'];
        $this->assertTrue($line->price_missing);
        $this->assertSame('0.00', (string) $line->subtotal);

        $data = $this->actingAs($this->owner)->getJson("/api/v1/quotes/{$q->id}")->assertOk()->json();
        $this->assertFalse($data['can_send']);
        $this->assertContains('missing_price', array_column($data['alerts'], 'type'));
    }

    public function test_stale_price_gets_non_blocking_alert(): void
    {
        $q = $this->quote([['pintura.latex_interior_paredes', ['area' => 40]]]);
        $l = $this->lines($q, 0);
        $this->assertTrue($l['Lija al agua']->price_is_stale); // precio de ejemplo con 60 días
        $this->assertFalse($l['Látex interior']->price_is_stale);

        $data = $this->actingAs($this->owner)->getJson("/api/v1/quotes/{$q->id}")->json();
        $this->assertTrue($data['can_send']);
        $this->assertContains('stale_price', array_column($data['alerts'], 'type'));
    }

    public function test_price_date_selects_historic_prices(): void
    {
        $latex = Material::withoutGlobalScopes()->where('company_id', $this->owner->company_id)->where('code', 'pintura.latex_interior')->first();
        Price::create(['company_id' => $this->owner->company_id, 'priceable_type' => 'material', 'priceable_id' => $latex->id, 'price' => '120000', 'valid_from' => today()->addDays(10)->toDateString(), 'source' => 'manual']);

        $q = $this->quote([['pintura.latex_interior_paredes', ['area' => 40]]]);
        $this->assertSame('96000.00', (string) $this->lines($q, 0)['Látex interior']->unit_price);

        $this->actingAs($this->owner)->postJson("/api/v1/quotes/{$q->id}/recalculate", ['price_date' => today()->addDays(10)->toDateString()])->assertOk();
        $this->assertSame('120000.00', (string) $this->lines($q->fresh(['items.lines']), 0)['Látex interior']->unit_price);
    }

    public function test_prices_including_iva_are_netted_before_margin(): void
    {
        // Criterio documentado: si los precios cargados incluyen IVA, se dividen por (1 + IVA) antes del margen.
        $this->owner->company->update(['prices_include_iva' => true]);
        $q = $this->quote([['pintura.latex_interior_paredes', ['area' => 40]]]);
        $latex = $this->lines($q, 0)['Látex interior'];
        $this->assertSame('79338.84', (string) $latex->unit_price); // 96000 / 1,21
    }
}
