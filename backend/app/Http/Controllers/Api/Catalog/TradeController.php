<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\TradeRequest;
use App\Models\Trade;
use Illuminate\Http\Request;

class TradeController extends Controller
{
    public function index(Request $request)
    {
        $q = Trade::query()->withCount(['workItems', 'materials', 'laborTasks'])->orderBy('sequence')->orderBy('name');
        if ($request->boolean('active')) {
            $q->where('is_active', true);
        }

        return ['data' => $q->get()];
    }

    public function store(TradeRequest $request)
    {
        return response()->json(Trade::create($request->validated()), 201);
    }

    public function show(Trade $trade)
    {
        return $trade->loadCount(['workItems', 'materials', 'laborTasks']);
    }

    public function update(TradeRequest $request, Trade $trade)
    {
        $trade->update($request->validated());

        return $trade;
    }

    public function destroy(Trade $trade)
    {
        if ($trade->workItems()->exists() || $trade->laborTasks()->exists()) {
            $trade->update(['is_active' => false]);

            return response()->json(['message' => 'El rubro tiene partidas o tareas: se desactivó en lugar de eliminarse.', 'deactivated' => true]);
        }
        $trade->delete();

        return response()->noContent();
    }
}
