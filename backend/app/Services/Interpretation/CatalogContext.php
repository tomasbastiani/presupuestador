<?php

namespace App\Services\Interpretation;

use App\Models\WorkItem;

/**
 * Catálogo activo de la empresa en el formato que reciben los intérpretes.
 */
class CatalogContext
{
    /** @return array<int, array> */
    public function forCompany(int $companyId): array
    {
        return WorkItem::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->whereHas('trade', fn ($t) => $t->where('is_active', true))
            ->with('trade')
            ->orderBy('code')
            ->get()
            ->map(fn (WorkItem $w) => [
                'code' => $w->code,
                'name' => $w->name,
                'trade' => $w->trade->name,
                'trade_code' => $w->trade->code,
                'measure_unit' => $w->measure_unit,
                'parameters' => $w->parameterDefinitions(),
                'keywords' => $w->keywords ?? [],
                'constants' => $w->trade->constants ?? [],
            ])->all();
    }
}
