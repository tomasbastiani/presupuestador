<?php

namespace Tests\Feature;

use App\Mail\QuoteMail;
use App\Models\Material;
use App\Models\Price;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\Interpretation\PdfTextExtractor;
use App\Services\Quotes\QuoteLifecycle;
use App\Services\Quotes\QuotePdfService;
use App\Services\Quotes\QuoteService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuoteLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = $this->createCompany('Ciclo SA');
    }

    private function quoteWithItems(): Quote
    {
        $service = app(QuoteService::class);
        $customer = \App\Models\Customer::create(['company_id' => $this->owner->company_id, 'name' => 'Cliente Uno', 'email' => 'cliente@test.test']);
        $quote = $service->create($this->owner->company, $this->owner, ['customer_id' => $customer->id, 'title' => 'Oficina']);
        $wi = WorkItem::withoutGlobalScopes()->where('company_id', $this->owner->company_id)->where('code', 'pintura.latex_interior_paredes')->first();
        $service->addWorkItem($quote, $wi, ['area' => 40, 'enduido' => true]);
        $wi2 = WorkItem::withoutGlobalScopes()->where('company_id', $this->owner->company_id)->where('code', 'durlock.tabique_70')->first();
        $service->addWorkItem($quote, $wi2, ['largo' => 4, 'aislacion' => true]);

        return $quote->fresh();
    }

    public function test_send_generates_pdf_mails_attachment_and_changes_status(): void
    {
        Mail::fake();
        $q = $this->quoteWithItems();

        $res = $this->actingAs($this->owner)->postJson("/api/v1/quotes/{$q->id}/send", ['email' => 'cliente@test.test', 'message' => 'Hola'])->assertOk();
        $this->assertSame('sent', $res->json('status'));
        $this->assertNotNull($res->json('sent_at'));

        Mail::assertQueued(QuoteMail::class, fn ($m) => $m->hasTo('cliente@test.test') && $m->quote->id === $q->id);
        $q = $q->fresh();
        Storage::disk('local')->assertExists($q->generated_pdf_path);
        $this->assertSame(['draft', 'sent'], $q->statusHistory()->pluck('to_status')->all());

        // Ya no se puede editar ni reenviar
        $this->actingAs($this->owner)->postJson("/api/v1/quotes/{$q->id}/send", ['email' => 'x@test.test'])->assertForbidden();
        $this->actingAs($this->owner)->postJson("/api/v1/quotes/{$q->id}/recalculate")->assertForbidden();
    }

    public function test_send_is_blocked_with_missing_prices(): void
    {
        Mail::fake();
        $latex = Material::withoutGlobalScopes()->where('company_id', $this->owner->company_id)->where('code', 'pintura.latex_interior')->first();
        Price::withoutGlobalScopes()->where('priceable_type', 'material')->where('priceable_id', $latex->id)->delete();
        $q = $this->quoteWithItems();

        $this->actingAs($this->owner)->postJson("/api/v1/quotes/{$q->id}/send", ['email' => 'cliente@test.test'])
            ->assertStatus(422)->assertJsonPath('message', 'No se puede enviar: hay líneas sin precio cargado.');
        Mail::assertNothingQueued();
        $this->assertSame('draft', $q->fresh()->status);

        // Con precio cargado a mano en la línea, se puede enviar
        $line = QuoteLine::where('material_id', $latex->id)->first();
        $this->actingAs($this->owner)->patchJson("/api/v1/quote-lines/{$line->id}", ['unit_price' => 95000, 'override_reason' => 'Precio del proveedor'])->assertOk();
        $this->actingAs($this->owner)->postJson("/api/v1/quotes/{$q->id}/send", ['email' => 'cliente@test.test'])->assertOk();
    }

    public function test_accept_reject_and_status_rules(): void
    {
        Mail::fake();
        $q = $this->quoteWithItems();
        $this->actingAs($this->owner)->patchJson("/api/v1/quotes/{$q->id}/status", ['status' => 'accepted'])->assertStatus(422);

        $this->actingAs($this->owner)->postJson("/api/v1/quotes/{$q->id}/send", ['email' => 'cliente@test.test'])->assertOk();
        $res = $this->actingAs($this->owner)->patchJson("/api/v1/quotes/{$q->id}/status", ['status' => 'accepted', 'note' => 'Arranca el lunes'])->assertOk();
        $this->assertSame('accepted', $res->json('status'));
        $this->assertNotNull($res->json('decided_at'));
        $this->assertSame('Arranca el lunes', $res->json('notes.0.body'));
        $this->assertDatabaseHas('usage_events', ['type' => 'QUOTE_ACCEPTED']);
    }

    public function test_new_version_and_duplicate_do_not_share_lines(): void
    {
        Mail::fake();
        $q = $this->quoteWithItems();
        $this->actingAs($this->owner)->postJson("/api/v1/quotes/{$q->id}/send", ['email' => 'cliente@test.test'])->assertOk();

        $v2 = $this->actingAs($this->owner)->postJson("/api/v1/quotes/{$q->id}/new-version")->assertCreated()->json();
        $this->assertSame($q->number, $v2['number']);
        $this->assertSame(2, $v2['version']);
        $this->assertSame($q->id, $v2['parent_quote_id']);
        $this->assertSame('draft', $v2['status']);
        $this->assertSame($q->fresh()->total, $v2['total']);
        $this->assertCount(2, $v2['versions']);

        $dup = $this->actingAs($this->owner)->postJson("/api/v1/quotes/{$q->id}/duplicate")->assertCreated()->json();
        $this->assertNotSame($q->number, $dup['number']);
        $this->assertSame(1, $dup['version']);

        $origLineIds = QuoteLine::whereIn('quote_item_id', $q->items()->pluck('id'))->pluck('id')->all();
        $v2LineIds = collect($v2['items'])->flatMap(fn ($i) => collect($i['lines'])->pluck('id'))->all();
        $dupLineIds = collect($dup['items'])->flatMap(fn ($i) => collect($i['lines'])->pluck('id'))->all();
        $this->assertCount(count($origLineIds), $v2LineIds);
        $this->assertEmpty(array_intersect($origLineIds, $v2LineIds));
        $this->assertEmpty(array_intersect($origLineIds, $dupLineIds));

        // Editar la versión 2 no toca la original
        $lineId = $v2['items'][0]['lines'][0]['id'];
        $this->actingAs($this->owner)->patchJson("/api/v1/quote-lines/{$lineId}", ['packs' => 5, 'override_reason' => 'Ajuste'])->assertOk();
        $this->assertSame('1.0000', (string) QuoteLine::find($origLineIds[0])->packs);
        $this->assertCount(count($q->assumptions), Quote::find($v2['id'])->assumptions);
    }

    public function test_expiration_only_affects_overdue_sent_quotes(): void
    {
        $service = app(QuoteService::class);
        $make = function (string $status, string $validUntil) use ($service) {
            $q = $service->create($this->owner->company, $this->owner);
            $q->update(['status' => $status, 'valid_until' => $validUntil]);

            return $q;
        };
        $today = CarbonImmutable::today();
        $sentOverdue = $make('sent', $today->subDay()->toDateString());
        $sentValid = $make('sent', $today->toDateString());
        $draftOverdue = $make('draft', $today->subDays(5)->toDateString());
        $accepted = $make('accepted', $today->subDays(5)->toDateString());

        $this->artisan('quotes:expire')->assertSuccessful();

        $this->assertSame('expired', $sentOverdue->fresh()->status);
        $this->assertSame('sent', $sentValid->fresh()->status);
        $this->assertSame('draft', $draftOverdue->fresh()->status);
        $this->assertSame('accepted', $accepted->fresh()->status);
        $this->assertSame(0, app(QuoteLifecycle::class)->expireOverdue());
    }

    public function test_summary_pdf_does_not_expose_margin_or_internal_costs(): void
    {
        $q = $this->quoteWithItems();
        $q->update(['technical_notes' => 'Se trabaja con el local vacío.']);
        $pdf = app(QuotePdfService::class);
        $html = $pdf->html($q->fresh());

        $this->assertStringContainsString('$ '.number_format((float) $q->total, 2, ',', '.'), $html);
        $this->assertStringContainsString('Condiciones y supuestos de este presupuesto', $html);
        $this->assertStringContainsString('Se trabaja con el local vacío.', $html);
        $this->assertStringNotContainsStringIgnoringCase('margen', $html);
        foreach (['cost_total', 'margin_amount', 'subtotal_materials', 'subtotal_labor'] as $field) {
            $this->assertStringNotContainsString(\App\Support\Dec::ars($q->{$field}), $html, "El PDF expone {$field}");
        }
        foreach (QuoteLine::whereIn('quote_item_id', $q->items()->pluck('id'))->get() as $line) {
            $this->assertStringNotContainsString($line->explanation, $html);
            $this->assertStringNotContainsString(\App\Support\Dec::ars($line->unit_price), $html);
        }
        $this->assertStringNotContainsString('Látex interior', $html); // resumen: sin detalle de materiales

        // El importe de las partidas suma exactamente el neto (margen prorrateado)
        $data = $pdf->viewData($q->fresh());
        $sum = collect($data['items'])->reduce(fn ($c, $i) => bcadd($c, str_replace(['$ ', '.', ','], ['', '', '.'], $i['price']), 2), '0');
        $this->assertSame((string) $q->net_total, $sum);

        // PDF real: se puede leer y tampoco tiene el margen
        $path = $pdf->store($q->fresh());
        $text = app(PdfTextExtractor::class)->extract(Storage::disk('local')->path($path));
        $this->assertStringContainsString('PRESUPUESTO', $text);
        $this->assertStringNotContainsStringIgnoringCase('margen', $text);
    }

    public function test_detailed_pdf_lists_materials_and_labor(): void
    {
        $q = $this->quoteWithItems();
        $q->update(['pdf_detail_level' => 'detailed']);
        $html = app(QuotePdfService::class)->html($q->fresh());
        $this->assertStringContainsString('Látex interior', $html);
        $this->assertStringContainsString('Mano de obra: Preparación de superficies', $html);
        $this->assertStringNotContainsStringIgnoringCase('margen', $html);

        $this->actingAs($this->owner)->get("/api/v1/quotes/{$q->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
