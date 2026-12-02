<?php

namespace App\Services\Calculation;

use App\Models\Company;
use App\Models\LaborTask;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\QuoteLine;
use App\Models\WorkItem;
use App\Support\Dec;
use Illuminate\Support\Facades\DB;

/**
 * Motor de cálculo determinista del presupuesto (SPEC §6).
 *
 * - Recalcula cada partida del catálogo con ItemCalculator.
 * - Conserva las líneas con override manual y las líneas "other".
 * - Suma totales con aritmética decimal (redondeo half up a 2 decimales por línea).
 * - Estima el cronograma por rubro.
 * Es idempotente: dos ejecuciones seguidas dan el mismo resultado.
 */
class QuoteCalculator
{
    /** @var array<int, string> errores por quote_item_id del último recálculo */
    public array $itemErrors = [];

    public function __construct(private ItemCalculator $items, private ScheduleEstimator $schedule)
    {
    }

    public function recalculate(Quote $quote): Quote
    {
        $company = Company::findOrFail($quote->company_id);
        $ctx = CalculationContext::forQuote($quote, $company);
        $this->itemErrors = [];

        DB::transaction(function () use ($quote, $company, $ctx) {
            $quote->load('items.lines');
            foreach ($quote->items as $item) {
                if ($item->work_item_id) {
                    $this->recalculateItem($item, $ctx);
                } else {
                    $this->refreshManualLines($item);
                }
            }
            $this->updateTotals($quote->fresh(['items.lines']), $company);
        });

        return $quote->fresh();
    }

    /**
     * Recalcula una partida del catálogo. Lanza ParameterValidationException si los parámetros no son válidos
     * cuando $strict; si no, registra el error y deja las líneas como estaban.
     */
    public function recalculateItem(QuoteItem $item, CalculationContext $ctx, bool $strict = false): void
    {
        $workItem = WorkItem::withoutGlobalScopes()->with(['trade', 'rules.material', 'rules.laborTask'])->find($item->work_item_id);
        if (! $workItem) {
            $this->itemErrors[$item->id] = 'La partida tipo ya no existe.';

            return;
        }

        try {
            $result = $this->items->compute($workItem, $item->parameters ?? [], $ctx);
        } catch (ParameterValidationException $e) {
            if ($strict) {
                throw $e;
            }
            $this->itemErrors[$item->id] = implode(' ', $e->errors);

            return;
        }

        $item->forceFill([
            'parameters' => $result['params'],
            'quantity' => $result['quantity'],
            'unit' => $result['unit'],
            'description' => $result['description'],
        ])->save();

        $existing = $item->lines()->get();
        $byRule = $existing->whereNotNull('consumption_rule_id')->keyBy('consumption_rule_id');
        $keptRuleIds = [];

        foreach ($result['lines'] as $i => $data) {
            $ruleId = $data['consumption_rule_id'];
            $keptRuleIds[] = $ruleId;
            /** @var QuoteLine|null $line */
            $line = $byRule[$ruleId] ?? null;
            if ($line && $line->is_override) {
                // Override manual: se conserva tal cual (solo se actualiza el orden).
                $line->update(['sort_order' => ($i + 1) * 10]);

                continue;
            }
            $attrs = collect($data)->except(['trade_id', 'pack_label'])->all();
            $attrs['sort_order'] = ($i + 1) * 10;
            $attrs['is_override'] = false;
            $attrs['override_reason'] = null;
            if ($line) {
                $line->update($attrs);
            } else {
                $item->lines()->create($attrs);
            }
        }

        // Líneas calculadas cuya regla ya no aplica (por ejemplo, una condición que dejó de cumplirse)
        foreach ($existing as $line) {
            if ($line->kind !== QuoteLine::OTHER && ! $line->is_override && ! in_array((int) $line->consumption_rule_id, array_map('intval', $keptRuleIds), true)) {
                $line->delete();
            }
        }
    }

    /** Las líneas de partidas manuales y "other" se suman tal como están: solo se recalcula su subtotal. */
    private function refreshManualLines(QuoteItem $item): void
    {
        foreach ($item->lines as $line) {
            $subtotal = (string) Dec::money(Dec::of($line->quantity)->multipliedBy(Dec::of($line->unit_price)));
            if ($subtotal !== (string) Dec::money($line->subtotal)) {
                $line->update(['subtotal' => $subtotal]);
            }
        }
    }

    public function updateTotals(Quote $quote, Company $company): void
    {
        $materials = Dec::money(0);
        $labor = Dec::money(0);
        $other = Dec::money(0);
        $hours = Dec::qty(0);
        $hoursByTrade = [];

        $taskTrades = LaborTask::withoutGlobalScopes()->whereIn('id', $quote->items->flatMap->lines->pluck('labor_task_id')->filter()->unique())->pluck('trade_id', 'id');

        foreach ($quote->items as $item) {
            foreach ($item->lines as $line) {
                $subtotal = Dec::money($line->subtotal);
                if ($line->kind === QuoteLine::MATERIAL) {
                    $materials = $materials->plus($subtotal);
                } elseif ($line->kind === QuoteLine::LABOR) {
                    $labor = $labor->plus($subtotal);
                    $h = Dec::qty($line->hours ?? 0);
                    $hours = $hours->plus($h);
                    $tradeId = $taskTrades[$line->labor_task_id] ?? null;
                    if ($tradeId) {
                        $hoursByTrade[$tradeId] = Dec::of($hoursByTrade[$tradeId] ?? 0)->plus($h);
                    }
                } else {
                    $other = $other->plus($subtotal);
                }
            }
        }

        $cost = $materials->plus($labor)->plus($other);
        $margin = Dec::money(Dec::pct($cost, $quote->margin_pct));
        $net = $cost->plus($margin);
        $iva = Dec::money(Dec::pct($net, $quote->iva_pct));
        $schedule = $this->schedule->estimate($hoursByTrade, (string) $company->work_hours_per_day);

        $quote->forceFill([
            'subtotal_materials' => (string) $materials,
            'subtotal_labor' => (string) $labor,
            'subtotal_other' => (string) $other,
            'cost_total' => (string) $cost,
            'margin_amount' => (string) $margin,
            'net_total' => (string) $net,
            'iva_amount' => (string) $iva,
            'total' => (string) $net->plus($iva),
            'labor_hours_total' => (string) $hours,
            'estimated_days' => $schedule['total_days'],
        ])->save();
    }

    /** @return array{entries: array, total_days: int} */
    public function schedule(Quote $quote): array
    {
        $quote->loadMissing('items.lines');
        $byTrade = [];
        $taskTrades = LaborTask::withoutGlobalScopes()->whereIn('id', $quote->items->flatMap->lines->pluck('labor_task_id')->filter()->unique())->pluck('trade_id', 'id');
        foreach ($quote->items->flatMap->lines as $line) {
            if ($line->kind === QuoteLine::LABOR && ($tradeId = $taskTrades[$line->labor_task_id] ?? null)) {
                $byTrade[$tradeId] = Dec::of($byTrade[$tradeId] ?? 0)->plus(Dec::of($line->hours ?? 0));
            }
        }
        $company = Company::findOrFail($quote->company_id);

        return $this->schedule->estimate($byTrade, (string) $company->work_hours_per_day);
    }
}
