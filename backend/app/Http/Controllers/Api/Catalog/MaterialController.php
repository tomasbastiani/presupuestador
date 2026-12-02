<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\MaterialRequest;
use App\Models\ConsumptionRule;
use App\Models\Material;
use App\Services\Pricing\PriceResolver;
use App\Services\Pricing\PriceService;
use Illuminate\Http\Request;

class MaterialController extends Controller
{
    public function index(Request $request, PriceResolver $resolver)
    {
        $q = Material::query()->with('trade:id,name')->orderBy('code');
        if ($tradeId = $request->query('trade_id')) {
            $q->where('trade_id', $tradeId);
        }
        if ($search = $request->query('q')) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
        }
        $company = $request->user()->company;
        $map = $resolver->mapFor($company->id, today());

        return ['data' => $q->get()->map(fn ($m) => $this->withPrice($m, $map[Material::PRICE_TYPE.':'.$m->id] ?? null, $resolver, $company->stale_price_days))];
    }

    public function store(MaterialRequest $request, PriceService $prices)
    {
        $data = $request->validated();
        $material = Material::create(collect($data)->except(['price', 'valid_from'])->all());
        if (! empty($data['price'])) {
            $prices->create(Material::PRICE_TYPE, $material->id, (string) $data['price'], $data['valid_from'] ?? today()->toDateString(), 'manual', $request->user()->id);
        }

        return response()->json($material, 201);
    }

    public function show(Material $material)
    {
        return $material->load('trade:id,name', 'prices');
    }

    public function update(MaterialRequest $request, Material $material)
    {
        $material->update(collect($request->validated())->except(['price', 'valid_from'])->all());

        return $material;
    }

    public function destroy(Material $material)
    {
        if (ConsumptionRule::where('material_id', $material->id)->exists()) {
            $material->update(['is_active' => false]);

            return response()->json(['message' => 'El material se usa en reglas: se desactivó en lugar de eliminarse.', 'deactivated' => true]);
        }
        $material->prices()->delete();
        $material->delete();

        return response()->noContent();
    }

    private function withPrice($m, $price, PriceResolver $resolver, int $staleDays): array
    {
        return array_merge($m->toArray(), ['current_price' => $price ? [
            'price' => $price->price, 'valid_from' => $price->valid_from->toDateString(), 'source' => $price->source,
            'is_stale' => $resolver->isStale($price, today(), $staleDays),
        ] : null]);
    }
}
