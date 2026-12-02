<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BulkAdjustRequest;
use App\Http\Requests\PriceRequest;
use App\Models\Price;
use App\Models\UsageEvent;
use App\Services\Pricing\PriceService;
use Illuminate\Http\Request;

class PriceController extends Controller
{
    public function index(Request $request, PriceService $prices)
    {
        $data = $request->validate([
            'type' => ['nullable', 'in:material,labor_task'],
            'trade_id' => ['nullable', 'integer'],
            'stale' => ['nullable', 'boolean'],
            'date' => ['nullable', 'date'],
        ]);
        $company = $request->user()->company;
        $rows = $prices->listing($company, $data['type'] ?? null, isset($data['trade_id']) ? (int) $data['trade_id'] : null, $request->boolean('stale'), $data['date'] ?? null);

        return [
            'data' => $rows,
            'example_prices' => self::hasExamplePrices($rows),
            'stale_price_days' => $company->stale_price_days,
        ];
    }

    public function store(PriceRequest $request, PriceService $prices)
    {
        $d = $request->validated();
        $price = $prices->create($d['priceable_type'], (int) $d['priceable_id'], (string) $d['price'], $d['valid_from'], 'manual', $request->user()->id);
        UsageEvent::record(UsageEvent::PRICES_UPDATED, ['mode' => 'manual', 'count' => 1]);

        return response()->json($price, 201);
    }

    public function bulkAdjust(BulkAdjustRequest $request, PriceService $prices)
    {
        $d = $request->validated();

        return $prices->bulkAdjust(
            $request->user()->company,
            (string) $d['percent'],
            $d['valid_from'],
            $d['trade_id'] ?? null,
            $d['priceable_type'] ?? null,
            $request->user()->id,
            ! $request->boolean('preview'),
        );
    }

    public function destroy(Price $price)
    {
        if ($price->source === 'seed_example' || $price->import_id) {
            return response()->json(['message' => 'Solo se pueden borrar precios cargados a mano.'], 422);
        }
        $price->delete();

        return response()->noContent();
    }

    /** Hay precios de ejemplo vigentes. */
    public static function hasExamplePrices(array $rows): bool
    {
        foreach ($rows as $r) {
            if (($r['current']['source'] ?? null) === 'seed_example') {
                return true;
            }
        }

        return false;
    }
}
