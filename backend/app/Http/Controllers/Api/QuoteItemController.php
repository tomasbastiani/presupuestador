<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quotes\OtherLineRequest;
use App\Http\Requests\Quotes\QuoteItemRequest;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\WorkItem;
use App\Services\Quotes\QuotePresenter;
use App\Services\Quotes\QuoteService;

class QuoteItemController extends Controller
{
    public function store(QuoteItemRequest $request, Quote $quote, QuoteService $service, QuotePresenter $presenter)
    {
        $this->authorize('update', $quote);
        $data = $request->validated();
        if (! empty($data['work_item_id'])) {
            $workItem = WorkItem::findOrFail($data['work_item_id']);
            $service->addWorkItem($quote, $workItem, $data['parameters'] ?? [], true, $data['notes'] ?? null);
        } else {
            $service->addManualItem($quote, $data);
        }

        return response()->json($presenter->full($quote->fresh()), 201);
    }

    public function update(QuoteItemRequest $request, Quote $quote, QuoteItem $item, QuoteService $service, QuotePresenter $presenter)
    {
        $this->authorize('update', $quote);
        $this->ensureBelongs($quote, $item);
        $service->updateItem($quote, $item, $request->validated());

        return $presenter->full($quote->fresh());
    }

    public function destroy(Quote $quote, QuoteItem $item, QuoteService $service, QuotePresenter $presenter)
    {
        $this->authorize('update', $quote);
        $this->ensureBelongs($quote, $item);
        $service->removeItem($quote, $item);

        return $presenter->full($quote->fresh());
    }

    public function storeLine(OtherLineRequest $request, Quote $quote, QuoteItem $item, QuoteService $service, QuotePresenter $presenter)
    {
        $this->authorize('update', $quote);
        $this->ensureBelongs($quote, $item);
        $service->addOtherLine($quote, $item, $request->validated());

        return response()->json($presenter->full($quote->fresh()), 201);
    }

    private function ensureBelongs(Quote $quote, QuoteItem $item): void
    {
        abort_unless((int) $item->quote_id === (int) $quote->id, 404);
    }
}
