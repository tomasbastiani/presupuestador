<?php

namespace Tests\Feature;

use App\Models\Quote;
use App\Models\User;
use App\Services\Interpretation\CatalogContext;
use App\Services\Interpretation\FakeInterpreter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InterpretationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.driver' => 'fake']);
        $this->owner = $this->createCompany('Interpreta SA');
    }

    private function fake(string $text): array
    {
        $catalog = app(CatalogContext::class)->forCompany($this->owner->company_id);

        return app(FakeInterpreter::class)->interpret($text, $catalog);
    }

    private function interpret(string $text): array
    {
        return $this->actingAs($this->owner)->postJson('/api/v1/quotes/interpret', ['text' => $text])->assertCreated()->json();
    }

    // ---- Driver fake: los 4 pedidos de ejemplo (SPEC §8.4) ----

    public function test_fake_example_1(): void
    {
        $r = $this->fake('Pintar departamento de 3 ambientes, 65 m² cubiertos, paredes y cielorrasos, látex interior blanco, 2 manos. Algunas paredes tienen humedad.');

        $this->assertSame(['pintura.latex_interior_paredes', 'pintura.latex_cielorraso'], array_column($r['items'], 'work_item_code'));
        $this->assertEquals(['area' => '162.5', 'manos' => '2'], $r['items'][0]['parameters']);
        $this->assertEquals(['area' => '65', 'manos' => '2'], $r['items'][1]['parameters']);
        $this->assertSame('Asumí superficie de paredes = 2,5 × 65 m² de superficie cubierta = 162,5 m², porque no se informó la medida.', $r['items'][0]['assumptions'][0]['text']);
        $this->assertSame('Asumí superficie de cielorraso = superficie cubierta (65 m²), porque no se informó la medida.', $r['items'][1]['assumptions'][0]['text']);
        $this->assertCount(1, $r['unrecognized']);
        $this->assertSame('Algunas paredes tienen humedad', $r['unrecognized'][0]['text']);
        $this->assertSame(['¿Las paredes con humedad necesitan tratamiento previo?'], $r['questions']);
    }

    public function test_fake_example_2(): void
    {
        $r = $this->fake('Tabique de durlock de 4 m de largo por 2,60 de alto, ambas caras, con lana de vidrio.');
        $this->assertSame(['durlock.tabique_70'], array_column($r['items'], 'work_item_code'));
        $this->assertEquals(['largo' => '4', 'alto' => '2.6', 'caras' => '2', 'aislacion' => 'true'], $r['items'][0]['parameters']);
        $this->assertSame([], $r['unrecognized']);
        $this->assertSame([], $r['questions']);
    }

    public function test_fake_example_3(): void
    {
        $r = $this->fake('Cielorraso de durlock en living de 5 x 4 y pintarlo con 2 manos.');
        $this->assertSame(['durlock.cielorraso', 'pintura.latex_cielorraso'], array_column($r['items'], 'work_item_code'));
        $this->assertEquals(['largo' => '5', 'ancho' => '4'], $r['items'][0]['parameters']);
        $this->assertEquals(['area' => '20', 'manos' => '2'], $r['items'][1]['parameters']);
        $this->assertSame([], $r['unrecognized']);
    }

    public function test_fake_example_4(): void
    {
        $r = $this->fake('Pintar paredes de una oficina de 40 m2 con enduido completo.');
        $this->assertSame(['pintura.latex_interior_paredes'], array_column($r['items'], 'work_item_code'));
        $this->assertEquals(['area' => '40', 'enduido' => 'true'], $r['items'][0]['parameters']);
        $this->assertSame([], $r['items'][0]['assumptions']); // no se aplica el factor de paredes
    }

    // ---- De punta a punta: interpretar + calcular ----

    public function test_interpret_example_1_creates_full_quote(): void
    {
        $q = $this->interpret('Pintar departamento de 3 ambientes, 65 m² cubiertos, paredes y cielorrasos, látex interior blanco, 2 manos. Algunas paredes tienen humedad.');

        $this->assertSame('fake', $q['ai_driver']);
        $this->assertSame('3766863.10', $q['total']); // mismo total que el cálculo manual del ejemplo 1
        $this->assertCount(2, $q['items']);
        $this->assertSame('162.5', $q['items'][0]['parameters']['area']);
        $assumptions = collect($q['assumptions']);
        $this->assertTrue($assumptions->every(fn ($a) => $a['status'] === 'suggested'));
        $this->assertSame('area', $assumptions->first()['parameter']);
        $this->assertSame('rule', $assumptions->first()['source']);
        $this->assertSame('Algunas paredes tienen humedad', $q['unrecognized'][0]['text']);
        $this->assertSame('¿Las paredes con humedad necesitan tratamiento previo?', $q['questions'][0]['text']);
        $this->assertStringContainsString('Pintar departamento', $q['source_text']);
    }

    public function test_interpret_examples_2_to_4_totals(): void
    {
        $this->assertSame('845141.44', $this->interpret('Tabique de durlock de 4 m de largo por 2,60 de alto, ambas caras, con lana de vidrio.')['total']);
        $this->assertSame('1572056.20', $this->interpret('Cielorraso de durlock en living de 5 x 4 y pintarlo con 2 manos.')['total']);

        $q = $this->interpret('Pintar paredes de una oficina de 40 m2 con enduido completo.');
        $this->assertSame('834397.85', $q['total']);
        $texts = array_column($q['assumptions'], 'text');
        $this->assertSame(['Pintura látex interior en paredes: Se usó el valor por defecto de cantidad de manos: 2.'], $texts);
    }

    public function test_missing_measure_goes_to_unrecognized_with_question(): void
    {
        $q = $this->interpret('Pintar las paredes del local.');
        $this->assertCount(0, $q['items']);
        $this->assertStringContainsString('falta superficie de paredes', $q['unrecognized'][0]['reason']);
        $this->assertNotEmpty($q['questions']);
    }

    public function test_correcting_an_assumption_updates_parameter_and_recalculates(): void
    {
        $q = $this->interpret('Pintar departamento de 3 ambientes, 65 m² cubiertos, paredes y cielorrasos, látex interior blanco, 2 manos.');
        $assumption = collect($q['assumptions'])->firstWhere('parameter', 'area');

        $res = $this->actingAs($this->owner)->patchJson("/api/v1/quote-assumptions/{$assumption['id']}", ['value' => '150'])->assertOk();
        $this->assertSame('150', $res->json('items.0.parameters.area'));
        $corrected = collect($res->json('assumptions'))->firstWhere('id', $assumption['id']);
        $this->assertSame('corrected', $corrected['status']);
        $this->assertSame('150', $corrected['value']);
        $this->assertNotSame($q['total'], $res->json('total'));

        $other = collect($q['assumptions'])->firstWhere('id', '!=', $assumption['id']);
        $this->actingAs($this->owner)->patchJson("/api/v1/quote-assumptions/{$other['id']}", ['status' => 'confirmed'])
            ->assertOk()->assertJsonPath('assumptions.1.status', 'confirmed');

        $u = $this->interpret('Pintar paredes de 40 m2. Arreglar la puerta.')['unrecognized'][0];
        $this->actingAs($this->owner)->patchJson("/api/v1/quote-unrecognized/{$u['id']}", ['resolved' => true])->assertOk();
    }

    public function test_pdf_with_text_is_interpreted_and_scanned_pdf_is_rejected(): void
    {
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>Pintar paredes de una oficina de 40 m2 con enduido completo.</p>')->output();
        $file = UploadedFile::fake()->createWithContent('pedido.pdf', $pdf);
        $res = $this->actingAs($this->owner)->post('/api/v1/quotes/interpret', ['file' => $file], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame('834397.85', $res->json('total'));
        $this->assertTrue($res->json('has_source_pdf'));
        $this->actingAs($this->owner)->get("/api/v1/quotes/{$res->json('id')}/source-pdf")->assertOk();

        $empty = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<div style="width:10px;height:10px;background:#000"></div>')->output();
        $file = UploadedFile::fake()->createWithContent('escaneado.pdf', $empty);
        $this->actingAs($this->owner)->post('/api/v1/quotes/interpret', ['file' => $file], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'escaneado'));
    }

    // ---- Driver anthropic simulado (sin red) ----

    private function useAnthropic(): void
    {
        config(['ai.driver' => 'auto', 'ai.anthropic.api_key' => 'test-key', 'ai.anthropic.model' => 'modelo-de-prueba',
            'ai.pricing.input_per_mtok' => '4', 'ai.pricing.output_per_mtok' => '20']);
    }

    private function aiResponse(array|string $payload): array
    {
        return [
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'modelo-de-prueba', 'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => is_string($payload) ? $payload : json_encode($payload)]],
            'usage' => ['input_tokens' => 2500, 'output_tokens' => 400],
        ];
    }

    public function test_anthropic_driver_filters_unknown_codes_invalid_params_and_injected_prices(): void
    {
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::response($this->aiResponse([
            'items' => [
                ['work_item_code' => 'durlock.tabique_70', 'description' => 'Tabique del living', 'confidence' => 0.9,
                    'parameters' => [
                        ['name' => 'largo', 'value' => '4'],
                        ['name' => 'caras', 'value' => '7'],          // inválido → default 2 + supuesto
                        ['name' => 'area', 'value' => '999'],          // derivado: se ignora
                        ['name' => 'precio', 'value' => '1'],          // no existe: se ignora
                    ],
                    'assumptions' => [['parameter' => 'alto', 'value' => '2.6', 'text' => 'Asumí 2,60 m de alto.']],
                    'unit_price' => 1, 'subtotal' => 1, 'total' => 1, 'quantity' => 1],
                ['work_item_code' => 'plomeria.canilla', 'description' => 'Cambiar canilla', 'confidence' => 0.5, 'parameters' => [], 'assumptions' => []],
            ],
            'unrecognized' => [],
            'questions' => ['¿El tabique lleva puerta?'],
            'total' => 1,
        ]))]);

        $q = $this->actingAs($this->owner)->postJson('/api/v1/quotes/interpret', ['text' => 'Tabique de 4 m'])->assertCreated()->json();

        Http::assertSent(fn ($req) => $req->hasHeader('x-api-key', 'test-key') && $req['model'] === 'modelo-de-prueba'
            && $req['output_config']['format']['type'] === 'json_schema');
        $this->assertSame('anthropic', $q['ai_driver']);
        $this->assertSame(2500, $q['ai_tokens_in']);
        $this->assertSame('0.018000', $q['ai_cost_usd']); // 2500×4/1M + 400×20/1M
        $this->assertCount(1, $q['items']);
        $this->assertSame('2', $q['items'][0]['parameters']['caras']);
        $this->assertSame('10.4', $q['items'][0]['parameters']['area']); // calculado por el sistema
        $this->assertSame('293800.00', $q['subtotal_materials']);       // el precio inyectado no se usa
        $this->assertStringContainsString('plomeria.canilla', $q['unrecognized'][0]['reason']);
        $texts = array_column($q['assumptions'], 'text');
        $this->assertContains('Asumí 2,60 m de alto.', $texts);
        $this->assertTrue(collect($texts)->contains(fn ($t) => str_contains($t, 'Valor inválido para caras con placa')));
        $this->assertSame('ai', collect($q['assumptions'])->firstWhere('text', 'Asumí 2,60 m de alto.')['source']);
        $this->assertSame('¿El tabique lleva puerta?', $q['questions'][0]['text']);
    }

    public function test_invalid_json_retries_once_then_falls_back_to_fake(): void
    {
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->aiResponse('esto no es json'))
            ->push($this->aiResponse('{"items": "mal"}'))]);

        $q = $this->actingAs($this->owner)->postJson('/api/v1/quotes/interpret', ['text' => 'Pintar paredes de una oficina de 40 m2 con enduido completo.'])
            ->assertCreated()->json();

        Http::assertSentCount(2);
        $this->assertSame('fake', $q['ai_driver']);
        $this->assertSame('834397.85', $q['total']);
    }

    public function test_invalid_json_then_valid_on_retry(): void
    {
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->aiResponse('{roto'))
            ->push($this->aiResponse(['items' => [['work_item_code' => 'pintura.latex_cielorraso', 'description' => 'Techo', 'confidence' => 0.8,
                'parameters' => [['name' => 'area', 'value' => '20']], 'assumptions' => []]], 'unrecognized' => [], 'questions' => []]))]);

        $q = $this->actingAs($this->owner)->postJson('/api/v1/quotes/interpret', ['text' => 'Pintar techo de 20 m2'])->assertCreated()->json();
        Http::assertSentCount(2);
        $this->assertSame('anthropic', $q['ai_driver']);
        $this->assertSame('20', $q['items'][0]['parameters']['area']);
    }

    public function test_api_error_falls_back_to_fake_without_retry_on_auth_error(): void
    {
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401)]);
        $q = $this->actingAs($this->owner)->postJson('/api/v1/quotes/interpret', ['text' => 'Pintar paredes de una oficina de 40 m2.'])->assertCreated()->json();
        Http::assertSentCount(1);
        $this->assertSame('fake', $q['ai_driver']);
    }

    public function test_interpretation_is_isolated_per_company(): void
    {
        $other = $this->createCompany('Otra');
        $q = $this->interpret('Pintar paredes de una oficina de 40 m2.');
        $a = $q['assumptions'][0];
        $this->actingAs($other)->patchJson("/api/v1/quote-assumptions/{$a['id']}", ['status' => 'confirmed'])->assertNotFound();
        $this->assertSame(1, Quote::withoutGlobalScopes()->count());
    }
}
