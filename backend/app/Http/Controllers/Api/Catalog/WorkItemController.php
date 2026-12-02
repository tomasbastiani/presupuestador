<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\WorkItemRequest;
use App\Models\QuoteItem;
use App\Models\WorkItem;
use App\Services\Calculation\CalculationContext;
use App\Services\Calculation\ItemCalculator;
use App\Support\Dec;
use Illuminate\Http\Request;

class WorkItemController extends Controller
{
    public function index(Request $request)
    {
        $q = WorkItem::query()->with(['trade:id,code,name,constants,sequence'])->withCount('rules')->orderBy('code');
        if ($tradeId = $request->query('trade_id')) {
            $q->where('trade_id', $tradeId);
        }
        if ($request->boolean('active')) {
            $q->where('is_active', true)->whereHas('trade', fn ($t) => $t->where('is_active', true));
        }

        return ['data' => $q->get()];
    }

    public function store(WorkItemRequest $request)
    {
        return response()->json(WorkItem::create($request->validated()), 201);
    }

    public function show(WorkItem $workItem)
    {
        return $workItem->load(['trade', 'rules.material', 'rules.laborTask']);
    }

    public function update(WorkItemRequest $request, WorkItem $workItem)
    {
        $workItem->update($request->validated());

        return $workItem->load(['trade', 'rules.material', 'rules.laborTask']);
    }

    public function destroy(WorkItem $workItem)
    {
        if (QuoteItem::where('work_item_id', $workItem->id)->exists()) {
            $workItem->update(['is_active' => false]);

            return response()->json(['message' => 'La partida se usa en presupuestos: se desactivó en lugar de eliminarse.', 'deactivated' => true]);
        }
        $workItem->delete();

        return response()->noContent();
    }

    /**
     * Probador: calcula la partida con parámetros de ejemplo, sin guardar nada.
     */
    public function test(Request $request, WorkItem $workItem, ItemCalculator $calculator)
    {
        $data = $request->validate(['parameters' => ['nullable', 'array'], 'price_date' => ['nullable', 'date']]);
        $ctx = CalculationContext::forCompany($request->user()->company, $data['price_date'] ?? null);
        $result = $calculator->compute($workItem, $data['parameters'] ?? [], $ctx);

        $materials = '0';
        $labor = '0';
        $hours = '0';
        foreach ($result['lines'] as $l) {
            if ($l['kind'] === 'material') {
                $materials = (string) Dec::of($materials)->plus($l['subtotal']);
            } else {
                $labor = (string) Dec::of($labor)->plus($l['subtotal']);
                $hours = (string) Dec::of($hours)->plus($l['hours']);
            }
        }

        return array_merge($result, [
            'totals' => [
                'materials' => (string) Dec::money($materials),
                'labor' => (string) Dec::money($labor),
                'cost' => (string) Dec::money(Dec::of($materials)->plus($labor)),
                'hours' => (string) Dec::qty($hours),
            ],
        ]);
    }
}
