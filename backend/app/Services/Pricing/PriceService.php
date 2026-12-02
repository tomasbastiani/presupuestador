<?php

namespace App\Services\Pricing;

use App\Models\Company;
use App\Models\LaborTask;
use App\Models\Material;
use App\Models\Price;
use App\Models\UsageEvent;
use App\Support\Dec;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Altas de precios con vigencia (nunca se pisan: siempre se agrega una fila) y ajuste masivo.
 */
class PriceService
{
    public function __construct(private PriceResolver $resolver)
    {
    }

    /** Ítems con precio (materiales y tareas) filtrados. */
    public function priceables(?string $type = null, ?int $tradeId = null): Collection
    {
        $items = collect();
        if (! $type || $type === Material::PRICE_TYPE) {
            $q = Material::query()->with('trade:id,name')->orderBy('code');
            if ($tradeId) {
                $q->where('trade_id', $tradeId);
            }
            $items = $items->concat($q->get()->map(fn ($m) => ['type' => Material::PRICE_TYPE, 'model' => $m]));
        }
        if (! $type || $type === LaborTask::PRICE_TYPE) {
            $q = LaborTask::query()->with('trade:id,name')->orderBy('code');
            if ($tradeId) {
                $q->where('trade_id', $tradeId);
            }
            $items = $items->concat($q->get()->map(fn ($t) => ['type' => LaborTask::PRICE_TYPE, 'model' => $t]));
        }

        return $items;
    }

    /**
     * Listado de precios vigentes con historial.
     */
    public function listing(Company $company, ?string $type, ?int $tradeId, bool $onlyStale, ?string $date = null): array
    {
        $date = $date ? CarbonImmutable::parse($date) : CarbonImmutable::today();
        $map = $this->resolver->mapFor($company->id, $date);
        $history = Price::query()->orderByDesc('valid_from')->orderByDesc('id')->get()
            ->groupBy(fn ($p) => $p->priceable_type.':'.$p->priceable_id);

        $rows = [];
        foreach ($this->priceables($type, $tradeId) as $entry) {
            $m = $entry['model'];
            $key = $entry['type'].':'.$m->id;
            $current = $map[$key] ?? null;
            $stale = $current ? $this->resolver->isStale($current, $date, $company->stale_price_days) : false;
            if ($onlyStale && ! ($stale || ! $current)) {
                continue;
            }
            $rows[] = [
                'priceable_type' => $entry['type'],
                'priceable_id' => $m->id,
                'code' => $m->code,
                'name' => $m->name,
                'unit' => $m->unit,
                'pack_label' => $m->pack_label ?? null,
                'trade_id' => $m->trade_id,
                'trade_name' => $m->trade?->name,
                'is_active' => $m->is_active,
                'current' => $current ? [
                    'price' => $current->price,
                    'valid_from' => $current->valid_from->toDateString(),
                    'source' => $current->source,
                    'is_stale' => $stale,
                ] : null,
                'history' => ($history[$key] ?? collect())->take(20)->map(fn ($p) => [
                    'id' => $p->id, 'price' => $p->price, 'valid_from' => $p->valid_from->toDateString(), 'source' => $p->source,
                ])->values(),
            ];
        }

        return $rows;
    }

    public function create(string $type, int $id, string $price, string $validFrom, string $source = 'manual', ?int $userId = null, ?int $importId = null): Price
    {
        return Price::create([
            'priceable_type' => $type,
            'priceable_id' => $id,
            'price' => (string) Dec::money($price),
            'valid_from' => $validFrom,
            'source' => $source,
            'import_id' => $importId,
            'created_by' => $userId,
        ]);
    }

    /**
     * Calcula (y opcionalmente aplica) un ajuste porcentual sobre los precios vigentes.
     *
     * @return array{count: int, rows: array<int, array>}
     */
    public function bulkAdjust(Company $company, string $percent, string $validFrom, ?int $tradeId, ?string $type, ?int $userId, bool $apply): array
    {
        $map = $this->resolver->mapFor($company->id, $validFrom);
        $factor = Dec::of(100)->plus(Dec::of($percent));
        $rows = [];

        foreach ($this->priceables($type, $tradeId) as $entry) {
            $m = $entry['model'];
            if (! $m->is_active) {
                continue;
            }
            $current = $map[$entry['type'].':'.$m->id] ?? null;
            if (! $current) {
                continue;
            }
            $new = Dec::money(Dec::div(Dec::of($current->price)->multipliedBy($factor), 100));
            $rows[] = [
                'priceable_type' => $entry['type'], 'priceable_id' => $m->id, 'code' => $m->code, 'name' => $m->name,
                'price_before' => (string) $current->price, 'price_after' => (string) $new,
            ];
        }

        if ($apply && $rows) {
            DB::transaction(function () use ($rows, $validFrom, $userId) {
                foreach ($rows as $r) {
                    $this->create($r['priceable_type'], $r['priceable_id'], $r['price_after'], $validFrom, 'bulk_adjust', $userId);
                }
            });
            $this->resolver->flush();
            UsageEvent::record(UsageEvent::PRICES_UPDATED, ['mode' => 'bulk_adjust', 'percent' => $percent, 'count' => count($rows)], $company->id);
        }

        return ['count' => count($rows), 'rows' => $rows];
    }
}
