<?php

namespace App\Services\Quotes;

use App\Exceptions\BusinessException;
use App\Models\Company;
use App\Models\Quote;
use App\Models\QuoteAssumption;
use App\Models\QuoteItem;
use App\Models\QuoteLine;
use App\Models\QuoteStatusHistory;
use App\Models\UsageEvent;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\Calculation\CalculationContext;
use App\Services\Calculation\ParameterResolver;
use App\Services\Calculation\QuoteCalculator;
use App\Support\Dec;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Alta y edición de presupuestos (borradores): numeración, partidas, líneas manuales y overrides.
 * Todo cambio termina en un recálculo con QuoteCalculator.
 */
class QuoteService
{
    public function __construct(private QuoteCalculator $calculator, private ParameterResolver $parameters)
    {
    }

    public function create(Company $company, User $user, array $data = []): Quote
    {
        return DB::transaction(function () use ($company, $user, $data) {
            $today = CarbonImmutable::today();
            $quote = Quote::create([
                'company_id' => $company->id,
                'customer_id' => $data['customer_id'] ?? null,
                'number' => $this->nextNumber($company, $today->year),
                'title' => $data['title'] ?? null,
                'status' => Quote::DRAFT,
                'version' => 1,
                'source_text' => $data['source_text'] ?? null,
                'price_date' => $data['price_date'] ?? $today->toDateString(),
                'valid_until' => $today->addDays($company->quote_validity_days)->toDateString(),
                'margin_pct' => (string) $company->default_margin_pct,
                'iva_pct' => (string) $company->iva_pct,
                'pdf_detail_level' => 'summary',
                'created_by' => $user->id,
                'assigned_user_id' => $user->id,
            ]);
            QuoteStatusHistory::create(['quote_id' => $quote->id, 'user_id' => $user->id, 'from_status' => null, 'to_status' => Quote::DRAFT]);
            UsageEvent::record(UsageEvent::QUOTE_CREATED, ['quote_id' => $quote->id], $company->id);

            return $quote;
        });
    }

    /** Número secuencial por empresa y año: P-2026-0001. */
    public function nextNumber(Company $company, int $year): string
    {
        $prefix = "{$company->quote_number_prefix}-{$year}-";
        $last = Quote::withoutGlobalScopes()->where('company_id', $company->id)->where('number', 'like', $prefix.'%')
            ->lockForUpdate()->pluck('number')
            ->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    public function assertEditable(Quote $quote): void
    {
        if (! $quote->isEditable()) {
            throw new BusinessException('Solo se pueden editar presupuestos en borrador. Creá una nueva versión para modificarlo.');
        }
    }

    /**
     * Agrega una partida del catálogo con sus parámetros. Si $recordDefaults, registra como supuesto
     * cada parámetro completado con su valor por defecto.
     */
    public function addWorkItem(Quote $quote, WorkItem $workItem, array $parameters, bool $recordDefaults = true, ?string $notes = null): QuoteItem
    {
        $company = Company::findOrFail($quote->company_id);
        $ctx = CalculationContext::forQuote($quote, $company);

        return DB::transaction(function () use ($quote, $workItem, $parameters, $recordDefaults, $notes, $ctx, $company) {
            $item = $quote->items()->create([
                'work_item_id' => $workItem->id,
                'description' => $workItem->name,
                'parameters' => $parameters,
                'unit' => $workItem->measure_unit,
                'sort_order' => ((int) $quote->items()->max('sort_order')) + 10,
                'notes' => $notes,
            ]);
            $this->calculator->recalculateItem($item, $ctx, true);

            if ($recordDefaults) {
                $this->recordDefaultAssumptions($quote, $item->fresh(), $workItem, $parameters);
            }
            $this->calculator->updateTotals($quote->fresh(['items.lines']), $company);

            return $item->fresh('lines');
        });
    }

    /** Supuestos "rule" para los parámetros que se completaron con su valor por defecto. */
    public function recordDefaultAssumptions(Quote $quote, QuoteItem $item, WorkItem $workItem, array $input, array $invalid = []): void
    {
        $constants = $workItem->trade?->constants ?? [];
        foreach ($workItem->parameterDefinitions() as $def) {
            if (! empty($def['derived']) || ! empty($def['silent_default'])) {
                continue;
            }
            $name = $def['name'];
            $given = $input[$name] ?? null;
            $wasMissing = $given === null || $given === '';
            if (! $wasMissing && ! isset($invalid[$name])) {
                continue;
            }
            $default = $this->parameters->defaultValue($def, $constants);
            if ($default === null || ($def['type'] ?? null) === 'boolean') {
                continue; // los booleanos sin informar (sin enduido, sin aislación) no se listan como supuesto
            }
            $value = $item->parameters[$name] ?? $default;
            $text = isset($invalid[$name])
                ? "Valor inválido para {$this->label($def)} ({$invalid[$name]}). Se usó el valor por defecto: ".$this->formatValue($def, $value).'.'
                : "Se usó el valor por defecto de {$this->label($def)}: ".$this->formatValue($def, $value).'.';
            QuoteAssumption::create([
                'quote_id' => $quote->id, 'quote_item_id' => $item->id, 'parameter' => $name, 'value' => (string) $value,
                'text' => "{$workItem->name}: {$text}", 'source' => 'rule', 'status' => 'suggested',
            ]);
        }
    }

    public function formatValue(array $def, mixed $value): string
    {
        if (($def['type'] ?? null) === 'select') {
            foreach ($def['options'] ?? [] as $o) {
                if ((string) ($o['value'] ?? '') === (string) $value) {
                    return $o['label'];
                }
            }
        }
        $unit = $def['unit'] ?? '';
        $unit = ['m2' => 'm²', 'u' => ''][$unit] ?? $unit;

        return (Dec::isNumeric($value) ? Dec::fmt($value, 4) : (string) $value).($unit ? " {$unit}" : '');
    }

    private function label(array $def): string
    {
        return mb_strtolower($def['label'] ?? $def['name']);
    }

    public function addManualItem(Quote $quote, array $data): QuoteItem
    {
        return $quote->items()->create([
            'work_item_id' => null,
            'description' => $data['description'],
            'parameters' => null,
            'quantity' => (string) Dec::qty($data['quantity'] ?? 1),
            'unit' => $data['unit'] ?? 'u',
            'sort_order' => ((int) $quote->items()->max('sort_order')) + 10,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /** Actualiza parámetros (o datos de una partida manual) y recalcula. */
    public function updateItem(Quote $quote, QuoteItem $item, array $data): QuoteItem
    {
        $company = Company::findOrFail($quote->company_id);

        return DB::transaction(function () use ($quote, $item, $data, $company) {
            $item->fill(collect($data)->only(['notes', 'sort_order'])->all());
            if (! $item->work_item_id) {
                $item->fill(collect($data)->only(['description', 'unit'])->all());
                if (isset($data['quantity'])) {
                    $item->quantity = (string) Dec::qty($data['quantity']);
                }
            }
            if ($item->work_item_id && array_key_exists('parameters', $data)) {
                $item->parameters = array_merge($item->parameters ?? [], $data['parameters'] ?? []);
            }
            $item->save();
            if ($item->work_item_id) {
                $this->calculator->recalculateItem($item, CalculationContext::forQuote($quote, $company), true);
            }
            $this->calculator->updateTotals($quote->fresh(['items.lines']), $company);

            return $item->fresh('lines');
        });
    }

    public function removeItem(Quote $quote, QuoteItem $item): void
    {
        DB::transaction(function () use ($quote, $item) {
            $item->delete();
            $this->calculator->updateTotals($quote->fresh(['items.lines']), Company::findOrFail($quote->company_id));
        });
    }

    /** Línea manual (flete, volquete, viáticos…). */
    public function addOtherLine(Quote $quote, QuoteItem $item, array $data): QuoteLine
    {
        $qty = Dec::qty($data['quantity']);
        $price = Dec::money($data['unit_price']);
        $line = $item->lines()->create([
            'kind' => QuoteLine::OTHER,
            'description' => $data['description'],
            'unit' => $data['unit'] ?? 'u',
            'quantity_raw' => (string) $qty,
            'waste_pct' => '0',
            'quantity' => (string) $qty,
            'unit_price' => (string) $price,
            'subtotal' => (string) Dec::money($qty->multipliedBy($price)),
            'explanation' => 'Línea cargada a mano',
            'sort_order' => ((int) $item->lines()->max('sort_order')) + 10,
        ]);
        $this->calculator->updateTotals($quote->fresh(['items.lines']), Company::findOrFail($quote->company_id));

        return $line;
    }

    /**
     * Override manual de cantidad (packs para materiales, cantidad para mano de obra / otros) y/o precio.
     * El recálculo no pisa estas líneas.
     */
    public function overrideLine(Quote $quote, QuoteLine $line, array $data): QuoteLine
    {
        $attrs = ['is_override' => $line->kind !== QuoteLine::OTHER, 'override_reason' => $data['override_reason'] ?? $line->override_reason];
        $unitPrice = array_key_exists('unit_price', $data) && $data['unit_price'] !== null ? Dec::money($data['unit_price']) : Dec::money($line->unit_price);
        $attrs['unit_price'] = (string) $unitPrice;
        if (array_key_exists('unit_price', $data) && $data['unit_price'] !== null) {
            $attrs['price_missing'] = false;
        }
        if (isset($data['description']) && $line->kind === QuoteLine::OTHER) {
            $attrs['description'] = $data['description'];
        }

        if ($line->kind === QuoteLine::MATERIAL) {
            $packs = isset($data['packs']) ? Dec::qty($data['packs']) : Dec::qty($line->packs ?? 0);
            $attrs['packs'] = (string) $packs;
            $attrs['subtotal'] = (string) Dec::money($packs->multipliedBy($unitPrice));
        } else {
            $qty = isset($data['quantity']) ? Dec::qty($data['quantity']) : Dec::qty($line->quantity);
            $attrs['quantity'] = (string) $qty;
            if ($line->kind === QuoteLine::OTHER) {
                $attrs['quantity_raw'] = (string) $qty;
            }
            if ($line->kind === QuoteLine::LABOR && $line->laborTask) {
                $attrs['hours'] = (string) Dec::qty($qty->multipliedBy(Dec::of($line->laborTask->hours_per_unit)));
            }
            $attrs['subtotal'] = (string) Dec::money($qty->multipliedBy($unitPrice));
        }
        if ($attrs['is_override']) {
            $attrs['explanation'] = $this->stripOverrideNote($line->explanation).' [editada manualmente: '.($attrs['override_reason'] ?: 'sin motivo').']';
        }

        $line->update($attrs);
        $this->calculator->updateTotals($quote->fresh(['items.lines']), Company::findOrFail($quote->company_id));

        return $line->fresh();
    }

    /** Revierte el override (vuelve a calcularse) o elimina una línea manual. */
    public function revertLine(Quote $quote, QuoteLine $line): void
    {
        if ($line->kind === QuoteLine::OTHER) {
            $line->delete();
        } else {
            $line->update(['is_override' => false, 'override_reason' => null, 'explanation' => $this->stripOverrideNote($line->explanation)]);
        }
        $this->calculator->recalculate($quote);
    }

    private function stripOverrideNote(?string $text): string
    {
        return (string) preg_replace('/ \[editada manualmente: .*\]$/u', '', (string) $text);
    }

    /**
     * Confirma o corrige un supuesto. Si corrige el valor de un parámetro, actualiza la partida y recalcula.
     */
    public function updateAssumption(Quote $quote, QuoteAssumption $assumption, array $data): void
    {
        DB::transaction(function () use ($quote, $assumption, $data) {
            $attrs = collect($data)->only(['show_in_pdf'])->all();
            if (isset($data['status'])) {
                $attrs['status'] = $data['status'];
            }
            if (array_key_exists('value', $data) && $assumption->parameter && $assumption->quote_item_id) {
                $item = $quote->items()->findOrFail($assumption->quote_item_id);
                $value = is_bool($data['value']) ? ($data['value'] ? 'true' : 'false') : $data['value'];
                $this->updateItem($quote, $item, ['parameters' => [$assumption->parameter => $value]]);
                $item = $item->fresh(['workItem']);
                $def = collect($item->workItem?->parameterDefinitions() ?? [])->firstWhere('name', $assumption->parameter) ?? ['name' => $assumption->parameter];
                $stored = $item->parameters[$assumption->parameter] ?? $value;
                $attrs['value'] = is_bool($stored) ? ($stored ? 'true' : 'false') : (string) $stored;
                $attrs['status'] = 'corrected';
                $attrs['text'] = ($item->workItem?->name ? $item->workItem->name.': ' : '').mb_strtolower($def['label'] ?? $assumption->parameter)
                    .' corregido a '.(is_bool($stored) ? ($stored ? 'sí' : 'no') : $this->formatValue($def, $stored)).'.';
            } elseif (! empty($data['text'])) {
                $attrs['text'] = $data['text'];
                $attrs['status'] = $data['status'] ?? 'corrected';
            }
            $assumption->update($attrs);
        });
    }

    public function changeStatus(Quote $quote, string $to, ?User $user, array $extra = []): void
    {
        $from = $quote->status;
        $quote->forceFill(array_merge(['status' => $to], $extra))->save();
        QuoteStatusHistory::create(['quote_id' => $quote->id, 'user_id' => $user?->id, 'from_status' => $from, 'to_status' => $to]);
    }
}
