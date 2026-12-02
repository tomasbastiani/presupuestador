<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\Price;
use App\Models\PriceImport;
use App\Services\Pricing\PriceResolver;
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PricesTest extends TestCase
{
    use RefreshDatabase;

    private function latex(int $companyId): Material
    {
        return Material::withoutGlobalScopes()->where('company_id', $companyId)->where('code', 'pintura.latex_interior')->firstOrFail();
    }

    public function test_current_price_depends_on_price_date(): void
    {
        $owner = $this->createCompany();
        $latex = $this->latex($owner->company_id);
        Price::withoutGlobalScopes()->where('priceable_id', $latex->id)->where('priceable_type', 'material')->delete();

        foreach ([['2026-01-01', '100'], ['2026-03-01', '120'], ['2026-06-01', '150']] as [$from, $price]) {
            Price::create(['company_id' => $owner->company_id, 'priceable_type' => 'material', 'priceable_id' => $latex->id, 'price' => $price, 'valid_from' => $from, 'source' => 'manual']);
        }
        $r = new PriceResolver();

        $this->assertNull($r->current($owner->company_id, 'material', $latex->id, '2025-12-31'));
        $this->assertSame('100.00', $r->current($owner->company_id, 'material', $latex->id, '2026-02-15')->price);
        $this->assertSame('120.00', $r->current($owner->company_id, 'material', $latex->id, '2026-03-01')->price);
        $this->assertSame('150.00', $r->current($owner->company_id, 'material', $latex->id, '2026-12-01')->price);

        $p = $r->current($owner->company_id, 'material', $latex->id, '2026-03-01');
        $this->assertFalse($r->isStale($p, '2026-03-31', 30));
        $this->assertTrue($r->isStale($p, '2026-04-01', 30));
    }

    public function test_new_price_never_overwrites_history(): void
    {
        $owner = $this->createCompany();
        $latex = $this->latex($owner->company_id);

        $this->actingAs($owner)->postJson('/api/v1/prices', [
            'priceable_type' => 'material', 'priceable_id' => $latex->id, 'price' => '101500,5', 'valid_from' => today()->toDateString(),
        ])->assertStatus(422); // con coma no es numeric para la API: el frontend envía punto

        $this->actingAs($owner)->postJson('/api/v1/prices', [
            'priceable_type' => 'material', 'priceable_id' => $latex->id, 'price' => '101500.50', 'valid_from' => today()->toDateString(),
        ])->assertCreated();

        $this->assertSame(2, Price::withoutGlobalScopes()->where('priceable_type', 'material')->where('priceable_id', $latex->id)->count());
        $row = collect($this->actingAs($owner)->getJson('/api/v1/prices?type=material')->assertOk()->json('data'))->firstWhere('code', 'pintura.latex_interior');
        $this->assertSame('101500.50', $row['current']['price']);
        $this->assertCount(2, $row['history']);
    }

    public function test_bulk_adjust_preview_and_apply(): void
    {
        $owner = $this->createCompany();
        $pintura = \App\Models\Trade::withoutGlobalScopes()->where('company_id', $owner->company_id)->where('code', 'pintura')->first();
        $before = Price::withoutGlobalScopes()->count();

        $preview = $this->actingAs($owner)->postJson('/api/v1/prices/bulk-adjust', [
            'percent' => 10, 'trade_id' => $pintura->id, 'priceable_type' => 'material', 'valid_from' => today()->toDateString(), 'preview' => true,
        ])->assertOk();
        $this->assertSame(6, $preview->json('count'));
        $this->assertSame($before, Price::withoutGlobalScopes()->count());
        $latexRow = collect($preview->json('rows'))->firstWhere('code', 'pintura.latex_interior');
        $this->assertSame('96000.00', $latexRow['price_before']);
        $this->assertSame('105600.00', $latexRow['price_after']);

        $this->actingAs($owner)->postJson('/api/v1/prices/bulk-adjust', [
            'percent' => 10, 'trade_id' => $pintura->id, 'priceable_type' => 'material', 'valid_from' => today()->toDateString(),
        ])->assertOk();
        $this->assertSame($before + 6, Price::withoutGlobalScopes()->count());
        $this->assertSame(6, Price::withoutGlobalScopes()->where('source', 'bulk_adjust')->count());
    }

    public function test_csv_import_with_row_errors_apply_and_rollback(): void
    {
        $owner = $this->createCompany();
        $csv = "tipo;codigo;precio\n"
            ."material;pintura.latex_interior;99.000,50\n"
            ."mano_obra;pintura.mo_paredes;2800\n"
            ."material;no.existe;100\n"
            ."herramienta;pintura.lija;100\n"
            ."material;pintura.lija;-5\n"
            ."material;pintura.latex_interior;1\n";
        $file = UploadedFile::fake()->createWithContent('precios.csv', $csv);

        $res = $this->actingAs($owner)->post('/api/v1/price-imports', ['file' => $file, 'valid_from' => today()->toDateString()], ['Accept' => 'application/json'])
            ->assertCreated();
        $this->assertSame('preview', $res->json('status'));
        $this->assertSame(2, $res->json('rows_ok'));
        $this->assertSame(4, $res->json('rows_error'));
        $this->assertSame([4, 5, 6, 7], array_column($res->json('errors'), 'row'));
        $this->assertSame('99000.50', $res->json('preview.0.precio_nuevo'));

        $id = $res->json('id');
        $before = Price::withoutGlobalScopes()->count();
        $this->actingAs($owner)->postJson("/api/v1/price-imports/{$id}/apply")->assertOk()->assertJsonPath('status', 'applied');
        $this->assertSame($before + 2, Price::withoutGlobalScopes()->count());

        CompanyContext::clear();
        $latex = $this->latex($owner->company_id);
        $this->assertSame('99000.50', (new PriceResolver())->current($owner->company_id, 'material', $latex->id, today())->price);

        $this->actingAs($owner)->postJson("/api/v1/price-imports/{$id}/apply")->assertStatus(422);
        $this->actingAs($owner)->postJson("/api/v1/price-imports/{$id}/rollback")->assertOk()->assertJsonPath('status', 'rolled_back');
        $this->assertSame($before, Price::withoutGlobalScopes()->count());
        CompanyContext::clear();
        $this->assertSame('96000.00', (new PriceResolver())->current($owner->company_id, 'material', $latex->id, today())->price);
        $this->assertSame('rolled_back', PriceImport::withoutGlobalScopes()->find($id)->status);
    }

    public function test_csv_template_and_missing_columns(): void
    {
        $owner = $this->createCompany();
        $this->actingAs($owner)->get('/api/v1/price-imports/template')->assertOk()->assertSee('tipo;codigo;precio');

        $file = UploadedFile::fake()->createWithContent('x.csv', "a;b\n1;2\n");
        $this->actingAs($owner)->post('/api/v1/price-imports', ['file' => $file, 'valid_from' => today()->toDateString()], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_prices_are_owner_only_and_isolated(): void
    {
        $a = $this->createCompany('A');
        $b = $this->createCompany('B');
        $estimator = $this->createEstimator($a->company);
        $latexA = $this->latex($a->company_id);

        $this->actingAs($estimator)->getJson('/api/v1/prices')->assertForbidden();
        $this->actingAs($b)->postJson('/api/v1/prices', [
            'priceable_type' => 'material', 'priceable_id' => $latexA->id, 'price' => 1, 'valid_from' => today()->toDateString(),
        ])->assertStatus(422);
        $codes = collect($this->actingAs($b)->getJson('/api/v1/prices')->json('data'));
        $this->assertTrue($codes->every(fn ($r) => $r['priceable_id'] !== $latexA->id || $r['priceable_type'] !== 'material'));
    }
}
