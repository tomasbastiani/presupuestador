<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Services\Pricing\PriceService;
use App\Support\Dec;
use Carbon\CarbonImmutable;

/**
 * Métricas del tablero (SPEC §10.6). Todo filtrado por empresa.
 *
 * Tasa de aceptación del mes = aceptados ÷ (aceptados + rechazados) decididos en el mes.
 */
class DashboardService
{
    public function __construct(private PriceService $prices)
    {
    }

    public function metrics(Company $company, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $from = $now->startOfMonth();
        $to = $now->endOfMonth();
        $base = fn () => Quote::withoutGlobalScopes()->where('company_id', $company->id);

        $created = $base()->whereBetween('created_at', [$from, $to])->count();
        $sentQuotes = $base()->whereBetween('sent_at', [$from, $to])->get(['id', 'total', 'created_at', 'sent_at']);
        $accepted = $base()->where('status', Quote::ACCEPTED)->whereBetween('decided_at', [$from, $to])->get(['id', 'total']);
        $rejected = $base()->where('status', Quote::REJECTED)->whereBetween('decided_at', [$from, $to])->count();
        $decided = $accepted->count() + $rejected;

        $avgHours = null;
        if ($sentQuotes->isNotEmpty()) {
            $avgHours = round($sentQuotes->avg(fn ($q) => $q->created_at->diffInMinutes($q->sent_at) / 60), 1);
        }

        $top = QuoteItem::query()
            ->join('quotes', 'quotes.id', '=', 'quote_items.quote_id')
            ->join('work_items', 'work_items.id', '=', 'quote_items.work_item_id')
            ->where('quotes.company_id', $company->id)
            ->where('quotes.created_at', '>=', $now->subDays(90))
            ->groupBy('work_items.code', 'work_items.name')
            ->selectRaw('work_items.code as code, work_items.name as name, count(*) as count')
            ->orderByDesc('count')->limit(5)->get()
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'count' => (int) $r->count]);

        $priceRows = $this->prices->listing($company, null, null, false, $now->toDateString());
        $stale = collect($priceRows)->filter(fn ($r) => $r['is_active'] && (! $r['current'] || $r['current']['is_stale']))->count();

        $expiring = $base()->with('customer:id,name')->where('status', Quote::SENT)
            ->whereBetween('valid_until', [$now->toDateString(), $now->addDays(3)->toDateString()])
            ->orderBy('valid_until')->get(['id', 'number', 'version', 'title', 'status', 'total', 'customer_id', 'valid_until', 'created_at']);

        return [
            'month' => [
                'label' => $from->locale('es')->isoFormat('MMMM YYYY'),
                'created' => $created,
                'sent' => $sentQuotes->count(),
                'accepted' => $accepted->count(),
                'rejected' => $rejected,
                'acceptance_rate' => $decided ? round($accepted->count() * 100 / $decided, 1) : null,
            ],
            'amounts' => [
                'quoted' => (string) $sentQuotes->reduce(fn ($c, $q) => $c->plus(Dec::money($q->total)), Dec::money(0)),
                'accepted' => (string) $accepted->reduce(fn ($c, $q) => $c->plus(Dec::money($q->total)), Dec::money(0)),
            ],
            'avg_hours_to_send' => $avgHours,
            'top_work_items' => $top,
            'stale_prices' => $stale,
            'expiring_soon' => $expiring,
            'example_prices' => collect($priceRows)->contains(fn ($r) => ($r['current']['source'] ?? null) === 'seed_example'),
        ];
    }
}
