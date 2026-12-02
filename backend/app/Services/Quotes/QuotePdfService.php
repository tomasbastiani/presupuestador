<?php

namespace App\Services\Quotes;

use App\Models\Company;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Services\Calculation\QuoteCalculator;
use App\Support\Dec;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * PDF del presupuesto para el cliente (A4, con marca). Nunca muestra costos internos, margen,
 * explicaciones de fórmulas ni overrides: cada partida se presenta con su precio final
 * (materiales + mano de obra + margen prorrateado).
 */
class QuotePdfService
{
    public function __construct(private QuoteCalculator $calculator)
    {
    }

    /** Datos que ve el cliente. */
    public function viewData(Quote $quote): array
    {
        $quote->load(['customer', 'items.lines.material', 'assumptions']);
        $company = Company::findOrFail($quote->company_id);

        $cost = Dec::of($quote->cost_total);
        $net = Dec::money($quote->net_total);
        $items = [];
        $allocated = Dec::money(0);
        $count = $quote->items->count();

        foreach ($quote->items->values() as $i => $item) {
            $itemCost = $item->lines->reduce(fn ($c, $l) => $c->plus(Dec::money($l->subtotal)), Dec::money(0));
            // Margen prorrateado según el peso de la partida en el costo; la última absorbe el redondeo.
            if ($i === $count - 1) {
                $price = $net->minus($allocated);
            } else {
                $price = $cost->isZero() ? Dec::money(0) : Dec::money(Dec::div($itemCost->multipliedBy($net), $cost));
            }
            $allocated = $allocated->plus($price);
            $items[] = [
                'description' => $item->description,
                'quantity' => Dec::fmt($item->quantity),
                'unit' => $this->unit($item->unit),
                'price' => Dec::ars($price),
                'materials' => $item->lines->where('kind', QuoteLine::MATERIAL)->map(fn ($l) => [
                    'description' => $l->description,
                    'quantity' => $l->packs !== null ? Dec::fmt($l->packs, 2).' × '.($l->material?->pack_label ?: $this->unit($l->unit)) : Dec::fmt($l->quantity).' '.$this->unit($l->unit),
                ])->values()->all(),
                'labor' => $item->lines->where('kind', QuoteLine::LABOR)->map(fn ($l) => [
                    'description' => $l->description,
                    'quantity' => Dec::fmt($l->quantity).' '.$this->unit($l->unit),
                ])->values()->all(),
                'other' => $item->lines->where('kind', QuoteLine::OTHER)->map(fn ($l) => [
                    'description' => $l->description,
                    'quantity' => Dec::fmt($l->quantity).' '.$this->unit($l->unit),
                ])->values()->all(),
            ];
        }

        $schedule = $this->calculator->schedule($quote)['entries'];
        $validUntil = $quote->valid_until ? CarbonImmutable::parse($quote->valid_until)->format('d/m/Y') : null;

        return [
            'company' => $company,
            'logo' => $this->logoDataUri($company),
            'color' => $company->primary_color ?: '#B45309',
            'quote' => $quote,
            'customer' => $quote->customer,
            'date' => CarbonImmutable::parse($quote->sent_at ?? $quote->created_at)->format('d/m/Y'),
            'valid_until' => $validUntil,
            'detailed' => $quote->pdf_detail_level === 'detailed',
            'items' => $items,
            'net' => Dec::ars($quote->net_total),
            'iva_pct' => Dec::fmt($quote->iva_pct),
            'iva' => Dec::ars($quote->iva_amount),
            'total' => Dec::ars($quote->total),
            'schedule' => $schedule,
            'estimated_days' => $quote->estimated_days,
            'assumptions' => $quote->assumptions->where('show_in_pdf', true)->pluck('text')->values()->all(),
            'technical_notes' => $quote->technical_notes,
        ];
    }

    public function html(Quote $quote): string
    {
        return view('pdf.quote', $this->viewData($quote))->render();
    }

    public function render(Quote $quote): string
    {
        return Pdf::loadHTML($this->html($quote))->setPaper('a4')->output();
    }

    /** Genera el PDF y lo guarda en storage/app/quotes/{id}/. Devuelve la ruta relativa. */
    public function store(Quote $quote): string
    {
        $path = "quotes/{$quote->id}/presupuesto-{$quote->number}-v{$quote->version}.pdf";
        Storage::disk('local')->put($path, $this->render($quote));
        $quote->forceFill(['generated_pdf_path' => $path])->save();

        return $path;
    }

    public function filename(Quote $quote): string
    {
        return "Presupuesto-{$quote->number}-v{$quote->version}.pdf";
    }

    private function unit(?string $unit): string
    {
        return ['m2' => 'm²', 'ml' => 'm', 'u' => 'u'][$unit] ?? (string) $unit;
    }

    private function logoDataUri(Company $company): ?string
    {
        if (! $company->logo_path || ! Storage::disk('local')->exists($company->logo_path)) {
            return null;
        }
        $mime = Storage::disk('local')->mimeType($company->logo_path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($company->logo_path));
    }
}
