<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PriceImport;
use App\Services\Pricing\PriceImportService;
use Illuminate\Http\Request;

class PriceImportController extends Controller
{
    public function index(PriceImportService $service)
    {
        return ['data' => PriceImport::query()->orderByDesc('id')->limit(30)->get()->map(fn ($i) => $service->present($i))];
    }

    public function template()
    {
        return response(PriceImportService::TEMPLATE, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla-precios.csv"',
        ]);
    }

    public function store(Request $request, PriceImportService $service)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'valid_from' => ['required', 'date'],
        ]);
        $import = $service->preview($request->user()->company, $request->file('file'), $data['valid_from'], $request->user()->id);

        return response()->json($service->present($import), 201);
    }

    public function show(PriceImport $priceImport, PriceImportService $service)
    {
        return $service->present($priceImport);
    }

    public function apply(Request $request, PriceImport $priceImport, PriceImportService $service)
    {
        return $service->present($service->apply($priceImport, $request->user()->id));
    }

    public function rollback(PriceImport $priceImport, PriceImportService $service)
    {
        return $service->present($service->rollback($priceImport));
    }
}
