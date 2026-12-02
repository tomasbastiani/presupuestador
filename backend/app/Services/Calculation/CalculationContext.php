<?php

namespace App\Services\Calculation;

use App\Models\Company;
use App\Models\Quote;
use Carbon\CarbonImmutable;

/**
 * Datos que necesita el motor para calcular una partida: empresa, fecha de precios e IVA.
 */
final class CalculationContext
{
    public function __construct(
        public int $companyId,
        public CarbonImmutable $priceDate,
        public int $staleDays,
        public bool $pricesIncludeIva,
        public string $ivaPct,
    ) {
    }

    public static function forQuote(Quote $quote, Company $company): self
    {
        return new self(
            $company->id,
            CarbonImmutable::parse($quote->price_date),
            (int) $company->stale_price_days,
            (bool) $company->prices_include_iva,
            (string) $quote->iva_pct,
        );
    }

    public static function forCompany(Company $company, ?string $priceDate = null): self
    {
        return new self(
            $company->id,
            $priceDate ? CarbonImmutable::parse($priceDate) : CarbonImmutable::today(),
            (int) $company->stale_price_days,
            (bool) $company->prices_include_iva,
            (string) $company->iva_pct,
        );
    }
}
