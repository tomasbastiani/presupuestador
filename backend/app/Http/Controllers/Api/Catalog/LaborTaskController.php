<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\LaborTaskRequest;
use App\Models\ConsumptionRule;
use App\Models\LaborTask;
use App\Services\Pricing\PriceResolver;
use App\Services\Pricing\PriceService;
use Illuminate\Http\Request;

class LaborTaskController extends Controller
{
    public function index(Request $request, PriceResolver $resolver)
    {
        $q = LaborTask::query()->with('trade:id,name')->orderBy('code');
        if ($tradeId = $request->query('trade_id')) {
            $q->where('trade_id', $tradeId);
        }
        $company = $request->user()->company;
        $map = $resolver->mapFor($company->id, today());

        return ['data' => $q->get()->map(function ($t) use ($map, $resolver, $company) {
            $price = $map[LaborTask::PRICE_TYPE.':'.$t->id] ?? null;

            return array_merge($t->toArray(), ['current_price' => $price ? [
                'price' => $price->price, 'valid_from' => $price->valid_from->toDateString(), 'source' => $price->source,
                'is_stale' => $resolver->isStale($price, today(), $company->stale_price_days),
            ] : null]);
        })];
    }

    public function store(LaborTaskRequest $request, PriceService $prices)
    {
        $data = $request->validated();
        $task = LaborTask::create(collect($data)->except(['price', 'valid_from'])->all());
        if (! empty($data['price'])) {
            $prices->create(LaborTask::PRICE_TYPE, $task->id, (string) $data['price'], $data['valid_from'] ?? today()->toDateString(), 'manual', $request->user()->id);
        }

        return response()->json($task, 201);
    }

    public function show(LaborTask $laborTask)
    {
        return $laborTask->load('trade:id,name', 'prices');
    }

    public function update(LaborTaskRequest $request, LaborTask $laborTask)
    {
        $laborTask->update(collect($request->validated())->except(['price', 'valid_from'])->all());

        return $laborTask;
    }

    public function destroy(LaborTask $laborTask)
    {
        if (ConsumptionRule::where('labor_task_id', $laborTask->id)->exists()) {
            $laborTask->update(['is_active' => false]);

            return response()->json(['message' => 'La tarea se usa en reglas: se desactivó en lugar de eliminarse.', 'deactivated' => true]);
        }
        $laborTask->prices()->delete();
        $laborTask->delete();

        return response()->noContent();
    }
}
