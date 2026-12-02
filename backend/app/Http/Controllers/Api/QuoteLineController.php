<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quotes\OverrideLineRequest;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Services\Quotes\QuotePresenter;
use App\Services\Quotes\QuoteService;

class QuoteLineController extends Controller
{
    public function update(OverrideLineRequest $request, QuoteLine $quoteLine, QuoteService $service, QuotePresenter $presenter)
    {
        $quote = $this->quoteOf($quoteLine);
        $this->authorize('update', $quote);
        $service->overrideLine($quote, $quoteLine, $request->validated());

        return $presenter->full($quote->fresh());
    }

    public function destroy(QuoteLine $quoteLine, QuoteService $service, QuotePresenter $presenter)
    {
        $quote = $this->quoteOf($quoteLine);
        $this->authorize('update', $quote);
        $service->revertLine($quote, $quoteLine);

        return $presenter->full($quote->fresh());
    }

    /** Resuelve el presupuesto con el scope de empresa: si es de otra empresa, 404. */
    private function quoteOf(QuoteLine $line): Quote
    {
        return Quote::query()->findOrFail($line->item()->value('quote_id'));
    }
}
