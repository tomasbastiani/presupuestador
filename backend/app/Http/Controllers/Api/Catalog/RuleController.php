<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\RuleRequest;
use App\Models\ConsumptionRule;
use App\Models\WorkItem;

class RuleController extends Controller
{
    public function index(WorkItem $workItem)
    {
        return ['data' => $workItem->rules()->with(['material', 'laborTask'])->get()];
    }

    public function store(RuleRequest $request, WorkItem $workItem)
    {
        $data = $request->validatedData();
        if (! $request->filled('sort_order')) {
            $data['sort_order'] = ((int) $workItem->rules()->max('sort_order')) + 10;
        }
        $rule = $workItem->rules()->create($data);

        return response()->json($rule->load(['material', 'laborTask']), 201);
    }

    public function show(WorkItem $workItem, ConsumptionRule $rule)
    {
        abort_unless((int) $rule->work_item_id === (int) $workItem->id, 404);

        return $rule->load(['material', 'laborTask']);
    }

    public function update(RuleRequest $request, WorkItem $workItem, ConsumptionRule $rule)
    {
        abort_unless((int) $rule->work_item_id === (int) $workItem->id, 404);
        $rule->update($request->validatedData());

        return $rule->load(['material', 'laborTask']);
    }

    public function destroy(WorkItem $workItem, ConsumptionRule $rule)
    {
        abort_unless((int) $rule->work_item_id === (int) $workItem->id, 404);
        $rule->delete();

        return response()->noContent();
    }
}
