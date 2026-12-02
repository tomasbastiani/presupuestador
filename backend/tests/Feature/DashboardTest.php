<?php

namespace Tests\Feature;

use App\Models\Quote;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\Quotes\QuoteService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-06-15 12:00:00');
        \Carbon\Carbon::setTestNow('2026-06-15 12:00:00');
        $this->owner = $this->createCompany('Tablero SA');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Carbon\Carbon::setTestNow();
        parent::tearDown();
    }

    private function quote(string $status, string $total, ?string $createdAt = null, ?string $sentAt = null, ?string $decidedAt = null, ?string $validUntil = null, ?User $owner = null): Quote
    {
        $owner ??= $this->owner;
        $q = app(QuoteService::class)->create($owner->company, $owner);
        $q->forceFill(array_filter([
            'status' => $status, 'total' => $total, 'created_at' => $createdAt, 'sent_at' => $sentAt,
            'decided_at' => $decidedAt, 'valid_until' => $validUntil,
        ], fn ($v) => $v !== null))->save();

        return $q;
    }

    public function test_monthly_metrics(): void
    {
        $this->quote('draft', '100.00', '2026-06-02 10:00');
        $this->quote('sent', '1000.50', '2026-06-03 10:00', '2026-06-03 14:00', null, '2026-06-17');   // vence en 2 días
        $this->quote('accepted', '2000.00', '2026-06-04 10:00', '2026-06-05 10:00', '2026-06-08 10:00');
        $this->quote('rejected', '500.00', '2026-06-04 10:00', '2026-06-04 12:00', '2026-06-09 10:00');
        $this->quote('accepted', '9999.00', '2026-05-04 10:00', '2026-05-05 10:00', '2026-05-08 10:00'); // otro mes
        $this->quote('sent', '300.00', '2026-05-20 10:00', '2026-05-21 10:00', null, '2026-06-30');       // no vence pronto

        $other = $this->createCompany('Otra');
        $this->quote('accepted', '777.00', '2026-06-04 10:00', '2026-06-05 10:00', '2026-06-08 10:00', null, $other);

        $d = $this->actingAs($this->owner)->getJson('/api/v1/dashboard')->assertOk()->json();

        $this->assertSame(4, $d['month']['created']);
        $this->assertSame(3, $d['month']['sent']);
        $this->assertSame(1, $d['month']['accepted']);
        $this->assertSame(1, $d['month']['rejected']);
        $this->assertEquals(50, $d['month']['acceptance_rate']);
        $this->assertSame('3500.50', $d['amounts']['quoted']);
        $this->assertSame('2000.00', $d['amounts']['accepted']);
        $this->assertEquals(10, $d['avg_hours_to_send']); // (4 + 24 + 2) / 3
        $this->assertCount(1, $d['expiring_soon']);
        $this->assertSame('1000.50', $d['expiring_soon'][0]['total']);
        $this->assertTrue($d['example_prices']);
        $this->assertSame(3, $d['stale_prices']); // lija, cinta de papel y tornillo T1 (precios de ejemplo viejos)
    }

    public function test_top_work_items(): void
    {
        $service = app(QuoteService::class);
        $q = $service->create($this->owner->company, $this->owner);
        $wi = fn ($code) => WorkItem::withoutGlobalScopes()->where('company_id', $this->owner->company_id)->where('code', $code)->first();
        $service->addWorkItem($q, $wi('pintura.latex_cielorraso'), ['area' => 10]);
        $service->addWorkItem($q, $wi('pintura.latex_cielorraso'), ['area' => 12]);
        $service->addWorkItem($q, $wi('durlock.tabique_70'), ['largo' => 3]);

        $d = $this->actingAs($this->owner)->getJson('/api/v1/dashboard')->json();
        $this->assertSame('pintura.latex_cielorraso', $d['top_work_items'][0]['code']);
        $this->assertSame(2, $d['top_work_items'][0]['count']);
        $this->assertSame(1, $d['top_work_items'][1]['count']);
    }
}
