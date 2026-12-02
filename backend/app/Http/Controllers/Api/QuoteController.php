<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quotes\QuoteStoreRequest;
use App\Http\Requests\Quotes\QuoteUpdateRequest;
use App\Models\Quote;
use App\Services\Calculation\QuoteCalculator;
use App\Services\Quotes\QuotePresenter;
use App\Services\Quotes\QuoteService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class QuoteController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'status' => ['nullable', 'string'],
            'customer_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
            'expiring' => ['nullable', 'boolean'],
        ]);
        $q = Quote::query()->with('customer:id,name')->orderByDesc('created_at')->orderByDesc('id');
        if (! empty($data['status'])) {
            $q->whereIn('status', explode(',', $data['status']));
        }
        if (! empty($data['customer_id'])) {
            $q->where('customer_id', $data['customer_id']);
        }
        if (! empty($data['from'])) {
            $q->whereDate('created_at', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $q->whereDate('created_at', '<=', $data['to']);
        }
        if (! empty($data['q'])) {
            $term = $data['q'];
            $q->where(fn ($w) => $w->where('number', 'like', "%{$term}%")->orWhere('title', 'like', "%{$term}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%")));
        }
        if ($request->boolean('expiring')) {
            $q->where('status', Quote::SENT)->whereBetween('valid_until', [CarbonImmutable::today()->toDateString(), CarbonImmutable::today()->addDays(3)->toDateString()]);
        }

        return $q->paginate($this->perPage($request), ['id', 'number', 'version', 'title', 'status', 'total', 'customer_id', 'created_at', 'valid_until', 'sent_at']);
    }

    public function store(QuoteStoreRequest $request, QuoteService $service, QuotePresenter $presenter)
    {
        $quote = $service->create($request->user()->company, $request->user(), $request->validated());

        return response()->json($presenter->full($quote), 201);
    }

    public function show(Quote $quote, QuotePresenter $presenter)
    {
        $this->authorize('view', $quote);

        return $presenter->full($quote);
    }

    public function update(QuoteUpdateRequest $request, Quote $quote, QuoteCalculator $calculator, QuotePresenter $presenter)
    {
        $this->authorize('update', $quote);
        $quote->update($request->validated());
        $calculator->recalculate($quote);

        return $presenter->full($quote->fresh());
    }

    public function destroy(Quote $quote)
    {
        $this->authorize('update', $quote);
        $quote->delete();

        return response()->noContent();
    }

    public function recalculate(Request $request, Quote $quote, QuoteCalculator $calculator, QuotePresenter $presenter)
    {
        $this->authorize('update', $quote);
        $data = $request->validate(['price_date' => ['nullable', 'date']]);
        if (! empty($data['price_date'])) {
            $quote->update(['price_date' => $data['price_date']]);
        }
        $calculator->recalculate($quote);

        return array_merge($presenter->full($quote->fresh()), ['item_errors' => $calculator->itemErrors]);
    }
}
