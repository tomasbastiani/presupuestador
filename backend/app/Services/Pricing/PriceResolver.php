<?php

namespace App\Services\Pricing;

use App\Models\Price;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Resuelve el precio vigente: el de mayor valid_from que sea <= la fecha de precios.
 * Cachea por empresa y fecha durante la vida del objeto.
 */
class PriceResolver
{
    /** @var array<string, array<string, Price>> */
    private array $cache = [];

    public function current(int $companyId, string $type, int $id, CarbonInterface|string $date): ?Price
    {
        $map = $this->mapFor($companyId, $date);

        return $map[$type.':'.$id] ?? null;
    }

    /** @return array<string, Price> clave "tipo:id" */
    public function mapFor(int $companyId, CarbonInterface|string $date): array
    {
        $day = CarbonImmutable::parse($date)->toDateString();
        $key = $companyId.'|'.$day;
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $map = [];
        $prices = Price::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereDate('valid_from', '<=', $day)
            ->orderByDesc('valid_from')->orderByDesc('id')
            ->get();
        foreach ($prices as $p) {
            $k = $p->priceable_type.':'.$p->priceable_id;
            $map[$k] ??= $p;
        }

        return $this->cache[$key] = $map;
    }

    public function isStale(Price $price, CarbonInterface|string $priceDate, int $staleDays): bool
    {
        $from = CarbonImmutable::parse($price->valid_from)->startOfDay();
        $date = CarbonImmutable::parse($priceDate)->startOfDay();

        return $from->diffInDays($date, false) > $staleDays;
    }

    public function flush(): void
    {
        $this->cache = [];
    }
}
