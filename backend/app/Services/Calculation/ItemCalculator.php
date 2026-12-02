<?php

namespace App\Services\Calculation;

use App\Models\ConsumptionRule;
use App\Models\LaborTask;
use App\Models\Material;
use App\Models\WorkItem;
use App\Services\Formula\FormulaEvaluator;
use App\Services\Formula\FormulaException;
use App\Services\Pricing\PriceResolver;
use App\Support\Dec;
use Brick\Math\BigDecimal;

/**
 * Cálculo determinista de UNA partida (sin persistir): parámetros → cantidad → líneas
 * de materiales y mano de obra con su explicación. Lo usan QuoteCalculator y el probador
 * de partidas del catálogo.
 */
class ItemCalculator
{
    public function __construct(
        private FormulaEvaluator $evaluator,
        private ParameterResolver $parameters,
        private PriceResolver $prices,
    ) {
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{params: array, defaults_used: array, invalid: array, quantity: string, unit: string, description: string, lines: array<int, array>}
     *
     * @throws ParameterValidationException
     */
    public function compute(WorkItem $workItem, array $input, CalculationContext $ctx, bool $fallbackToDefault = false): array
    {
        $workItem->loadMissing(['trade', 'rules.material', 'rules.laborTask']);
        $constants = $workItem->trade?->constants ?? [];

        $resolved = $this->parameters->resolve($workItem->parameterDefinitions(), $input, $constants, $fallbackToDefault);
        if ($resolved['errors']) {
            throw new ParameterValidationException($resolved['errors']);
        }
        $params = $resolved['values'];
        $vars = array_merge($constants, array_filter($params, fn ($v) => $v !== null));

        try {
            $quantity = $this->evaluator->evaluateNumber($workItem->quantity_formula, $vars);
        } catch (FormulaException $e) {
            throw new ParameterValidationException(['quantity' => 'Fórmula de cantidad: '.$e->getMessage()]);
        }
        $vars['quantity'] = $quantity;

        $lines = [];
        foreach ($workItem->rules as $rule) {
            try {
                if ($rule->condition && ! $this->evaluator->evaluateBool($rule->condition, $vars)) {
                    continue;
                }
                $raw = $this->evaluator->evaluateNumber($rule->formula, $vars);
            } catch (FormulaException $e) {
                throw new ParameterValidationException(['rule_'.$rule->id => 'Regla "'.$this->ruleName($rule).'": '.$e->getMessage()]);
            }
            $line = $this->computeLine($rule, $raw, $vars, $ctx);
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return [
            'params' => $params,
            'defaults_used' => $resolved['defaults_used'],
            'invalid' => $resolved['invalid'],
            'quantity' => (string) Dec::qty($quantity),
            'unit' => $workItem->measure_unit,
            'description' => $this->render($workItem->description_template ?: $workItem->name, $vars),
            'lines' => $lines,
        ];
    }

    /**
     * Calcula una línea a partir de la cantidad cruda de la regla.
     */
    public function computeLine(ConsumptionRule $rule, BigDecimal $raw, array $vars, CalculationContext $ctx): ?array
    {
        $waste = Dec::of($rule->waste_pct ?? 0);
        $rawQty = Dec::qty($raw);
        $qty = Dec::qty($rawQty->plus(Dec::pct($rawQty, $waste)));
        $explanation = $this->render($rule->explanation_template ?: $rule->formula, $vars);

        if ($rule->kind === 'material') {
            /** @var Material|null $material */
            $material = $rule->material;
            if (! $material) {
                return null;
            }
            $packSize = Dec::of($material->pack_size);
            $packs = $packSize->isZero() ? $qty : Dec::ceil(Dec::div($qty, $packSize));
            [$unitPrice, $from, $stale, $missing] = $this->price(Material::PRICE_TYPE, $material->id, $ctx);
            $subtotal = Dec::money($packs->multipliedBy($unitPrice));

            $explanation .= ' = '.Dec::fmt($rawQty).' '.$material->unit;
            if ($waste->isPositive()) {
                $explanation .= ' + '.Dec::fmt($waste).' % desperdicio = '.Dec::fmt($qty).' '.$material->unit;
            }
            if (! $packSize->isEqualTo(1) || $material->pack_label) {
                $explanation .= ' → '.Dec::fmt($packs, 0).' × '.($material->pack_label ?: Dec::fmt($packSize).' '.$material->unit);
            }

            return [
                'kind' => 'material',
                'consumption_rule_id' => $rule->id,
                'material_id' => $material->id,
                'labor_task_id' => null,
                'trade_id' => $material->trade_id,
                'description' => $material->name,
                'pack_label' => $material->pack_label,
                'unit' => $material->unit,
                'quantity_raw' => (string) $rawQty,
                'waste_pct' => (string) Dec::money($waste),
                'quantity' => (string) $qty,
                'packs' => (string) Dec::qty($packs),
                'hours' => null,
                'unit_price' => (string) $unitPrice,
                'price_valid_from' => $from,
                'price_is_stale' => $stale,
                'price_missing' => $missing,
                'subtotal' => (string) $subtotal,
                'explanation' => $explanation,
            ];
        }

        /** @var LaborTask|null $task */
        $task = $rule->laborTask;
        if (! $task) {
            return null;
        }
        $hours = Dec::qty($qty->multipliedBy(Dec::of($task->hours_per_unit)));
        [$unitPrice, $from, $stale, $missing] = $this->price(LaborTask::PRICE_TYPE, $task->id, $ctx);
        $subtotal = Dec::money($qty->multipliedBy($unitPrice));

        $explanation .= ' = '.Dec::fmt($qty).' '.$task->unit.' × '.Dec::fmt($task->hours_per_unit, 4).' h/'.$task->unit.' = '.Dec::fmt($hours).' h';

        return [
            'kind' => 'labor',
            'consumption_rule_id' => $rule->id,
            'material_id' => null,
            'labor_task_id' => $task->id,
            'trade_id' => $task->trade_id,
            'description' => $task->name,
            'pack_label' => null,
            'unit' => $task->unit,
            'quantity_raw' => (string) $rawQty,
            'waste_pct' => (string) Dec::money($waste),
            'quantity' => (string) $qty,
            'packs' => null,
            'hours' => (string) $hours,
            'unit_price' => (string) $unitPrice,
            'price_valid_from' => $from,
            'price_is_stale' => $stale,
            'price_missing' => $missing,
            'subtotal' => (string) $subtotal,
            'explanation' => $explanation,
        ];
    }

    /**
     * @return array{0: BigDecimal, 1: ?string, 2: bool, 3: bool} [precio neto, vigente desde, desactualizado, faltante]
     */
    private function price(string $type, int $id, CalculationContext $ctx): array
    {
        $price = $this->prices->current($ctx->companyId, $type, $id, $ctx->priceDate);
        if (! $price) {
            return [Dec::money(0), null, false, true];
        }
        $value = Dec::of($price->price);
        if ($ctx->pricesIncludeIva) {
            // Criterio: si los precios cargados incluyen IVA se netean antes de aplicar margen e IVA.
            $value = Dec::div($value, Dec::of(100)->plus(Dec::of($ctx->ivaPct)))->multipliedBy(100);
        }

        return [
            Dec::money($value),
            $price->valid_from->toDateString(),
            $this->prices->isStale($price, $ctx->priceDate, $ctx->staleDays),
            false,
        ];
    }

    /**
     * Reemplaza {variable} por su valor con formato argentino. Booleanos → "sí"/"no".
     */
    public function render(string $template, array $vars): string
    {
        return preg_replace_callback('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', function ($m) use ($vars) {
            if (! array_key_exists($m[1], $vars)) {
                return $m[0];
            }
            $v = $vars[$m[1]];
            if (is_bool($v)) {
                return $v ? 'sí' : 'no';
            }
            if ($v instanceof BigDecimal || Dec::isNumeric($v)) {
                return Dec::fmt($v, 2);
            }

            return (string) $v;
        }, $template);
    }

    private function ruleName(ConsumptionRule $rule): string
    {
        return $rule->material?->name ?? $rule->laborTask?->name ?? $rule->formula;
    }
}
