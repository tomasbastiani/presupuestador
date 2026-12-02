<?php

namespace App\Services\Quotes;

use App\Models\Quote;
use App\Models\QuoteLine;
use App\Services\Calculation\QuoteCalculator;
use Carbon\CarbonImmutable;

/**
 * Arma la respuesta completa de un presupuesto: partidas, líneas, supuestos, alertas y cronograma.
 */
class QuotePresenter
{
    public function __construct(private QuoteCalculator $calculator)
    {
    }

    public function full(Quote $quote): array
    {
        $quote->load([
            'customer', 'items.lines.material', 'items.workItem:id,code,name,parameters,measure_unit,trade_id', 'assumptions', 'unrecognized', 'questions',
            'statusHistory.user:id,name', 'notes.user:id,name',
        ]);

        $items = $quote->items->map(function ($item) {
            $lines = $item->lines->map(function (QuoteLine $l) {
                $arr = $l->toArray();
                unset($arr['material']);
                $arr['pack_label'] = $l->material?->pack_label;

                return $arr;
            });
            $subtotal = $item->lines->reduce(fn ($c, $l) => bcadd($c, (string) $l->subtotal, 2), '0');

            return array_merge($item->toArray(), ['lines' => $lines, 'subtotal' => $subtotal]);
        });

        $schedule = $this->calculator->schedule($quote);
        $alerts = $this->alerts($quote);

        $versions = Quote::query()->where('number', $quote->number)->orderBy('version')->get(['id', 'number', 'version', 'status']);

        return array_merge($quote->toArray(), [
            'has_source_pdf' => (bool) $quote->source_pdf_path,
            'items' => $items,
            'alerts' => $alerts,
            'schedule' => $schedule['entries'],
            'versions' => $versions,
            'can_send' => ! collect($alerts)->contains('type', 'missing_price') && $quote->items->isNotEmpty(),
        ]);
    }

    /** @return array<int, array{type: string, message: string, line_id?: int}> */
    public function alerts(Quote $quote): array
    {
        $alerts = [];
        foreach ($quote->items as $item) {
            foreach ($item->lines as $line) {
                if ($line->price_missing && ! $line->is_override) {
                    $alerts[] = ['type' => 'missing_price', 'message' => "Sin precio cargado: {$line->description}", 'line_id' => $line->id];
                } elseif ($line->price_is_stale && ! $line->is_override) {
                    $alerts[] = ['type' => 'stale_price', 'message' => "Precio desactualizado: {$line->description} (vigente desde ".CarbonImmutable::parse($line->price_valid_from)->format('d/m/Y').')', 'line_id' => $line->id];
                }
            }
        }
        if ($quote->status === Quote::SENT && $quote->valid_until && CarbonImmutable::parse($quote->valid_until)->isPast()) {
            $alerts[] = ['type' => 'expired', 'message' => 'La validez del presupuesto ya venció.'];
        }
        $pending = $quote->assumptions->where('status', 'suggested')->count();
        if ($pending) {
            $alerts[] = ['type' => 'unconfirmed', 'message' => "Hay {$pending} supuesto(s) sin confirmar."];
        }

        return $alerts;
    }
}
