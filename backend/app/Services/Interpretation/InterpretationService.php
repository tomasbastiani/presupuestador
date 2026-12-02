<?php

namespace App\Services\Interpretation;

use App\Models\Company;
use App\Models\Quote;
use App\Models\QuoteAssumption;
use App\Models\QuoteQuestion;
use App\Models\QuoteUnrecognized;
use App\Models\UsageEvent;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\Calculation\ParameterResolver;
use App\Services\Calculation\ParameterValidationException;
use App\Services\Calculation\QuoteCalculator;
use App\Services\Quotes\QuoteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Orquesta la interpretación: elige el driver, valida/reintenta/cae al fake, filtra lo que la IA
 * no puede decidir, crea el borrador con partidas, supuestos, no reconocidos y preguntas, y calcula.
 */
class InterpretationService
{
    public function __construct(
        private CatalogContext $catalogContext,
        private ParameterResolver $parameters,
        private QuoteService $quotes,
        private QuoteCalculator $calculator,
        private FakeInterpreter $fake,
    ) {
    }

    public function driver(): QuoteInterpreter
    {
        $driver = config('ai.driver', 'auto');
        if ($driver === 'auto') {
            $driver = config('ai.anthropic.api_key') && config('ai.anthropic.model') ? 'anthropic' : 'fake';
        }

        return $driver === 'anthropic' ? app(AnthropicInterpreter::class) : $this->fake;
    }

    /**
     * Interpreta con el driver configurado: un reintento si la respuesta no valida; si vuelve a fallar, driver fake.
     */
    public function run(string $text, array $catalog): array
    {
        $driver = $this->driver();
        if ($driver instanceof FakeInterpreter) {
            return $driver->interpret($text, $catalog);
        }

        $attempts = 0;
        $tokensIn = 0;
        $tokensOut = 0;
        while (true) {
            $attempts++;
            try {
                $result = $driver->interpret($text, $catalog);
                $result['meta']['attempts'] = $attempts;

                return $result;
            } catch (InterpretationException $e) {
                Log::warning('Interpretación con IA fallida', ['driver' => $driver->name(), 'attempt' => $attempts, 'error' => $e->getMessage()]);
                if (! $e->retryable || $attempts >= 2) {
                    $result = $this->fake->interpret($text, $catalog);
                    $result['meta']['fallback_from'] = $driver->name();
                    $result['meta']['fallback_reason'] = $e->getMessage();

                    return $result;
                }
            }
        }
    }

    public function interpretAndCreate(Company $company, User $user, string $text, array $options = []): Quote
    {
        $catalog = $this->catalogContext->forCompany($company->id);
        $result = $this->run($text, $catalog);
        $meta = $result['meta'] ?? [];

        return DB::transaction(function () use ($company, $user, $text, $options, $result, $meta) {
            $quote = $this->quotes->create($company, $user, [
                'customer_id' => $options['customer_id'] ?? null,
                'title' => $options['title'] ?? Str::limit(trim(preg_replace('/\s+/', ' ', $text)), 80),
                'source_text' => $text,
            ]);
            $quote->forceFill([
                'source_pdf_path' => $options['source_pdf_path'] ?? null,
                'ai_driver' => $meta['driver'] ?? 'fake',
                'ai_tokens_in' => $meta['tokens_in'] ?? null,
                'ai_tokens_out' => $meta['tokens_out'] ?? null,
                'ai_cost_usd' => $meta['cost_usd'] ?? null,
            ])->save();

            $this->apply($quote, $result);
            $this->calculator->recalculate($quote);

            UsageEvent::record(UsageEvent::QUOTE_INTERPRETED, [
                'quote_id' => $quote->id, 'driver' => $meta['driver'] ?? 'fake', 'model' => $meta['model'] ?? null,
                'tokens_in' => $meta['tokens_in'] ?? null, 'tokens_out' => $meta['tokens_out'] ?? null, 'cost_usd' => $meta['cost_usd'] ?? null,
                'fallback_from' => $meta['fallback_from'] ?? null, 'items' => count($result['items']),
            ], $company->id);

            return $quote->fresh();
        });
    }

    /** Aplica el resultado ya interpretado sobre un presupuesto borrador. */
    public function apply(Quote $quote, array $result): void
    {
        $source = ($result['meta']['driver'] ?? 'fake') === 'fake' ? 'rule' : 'ai';
        $workItems = WorkItem::withoutGlobalScopes()->with('trade')->where('company_id', $quote->company_id)
            ->where('is_active', true)->get()->keyBy('code');

        foreach ($result['items'] as $item) {
            /** @var WorkItem|null $wi */
            $wi = $workItems[$item['work_item_code']] ?? null;
            if (! $wi || ! $wi->trade?->is_active) {
                $this->unrecognized($quote, $item['description'] ?: $item['work_item_code'], "La partida \"{$item['work_item_code']}\" no existe en el catálogo activo.");

                continue;
            }

            // Solo parámetros definidos y no derivados: todo lo demás (precios, cantidades, horas…) se ignora.
            $defs = collect($wi->parameterDefinitions())->filter(fn ($d) => empty($d['derived']))->keyBy('name');
            $input = array_intersect_key($item['parameters'] ?? [], $defs->all());
            $constants = $wi->trade->constants ?? [];
            $resolved = $this->parameters->resolve($wi->parameterDefinitions(), $input, $constants, true);
            $clean = $input;
            foreach (array_keys($resolved['invalid']) as $bad) {
                unset($clean[$bad]);
            }

            try {
                $quoteItem = $this->quotes->addWorkItem($quote, $wi, $clean, false, $item['description'] ?: null);
            } catch (ParameterValidationException $e) {
                $this->unrecognized($quote, $item['description'] ?: $wi->name, $wi->name.': '.implode(' ', $e->errors));
                QuoteQuestion::create(['quote_id' => $quote->id, 'text' => "¿Podés confirmar las medidas de «{$wi->name}»?"]);

                continue;
            }

            $assumed = [];
            foreach ($item['assumptions'] ?? [] as $a) {
                $param = $a['parameter'] && $defs->has($a['parameter']) ? $a['parameter'] : null;
                QuoteAssumption::create([
                    'quote_id' => $quote->id, 'quote_item_id' => $param ? $quoteItem->id : null, 'parameter' => $param,
                    'value' => $param ? (string) ($quoteItem->parameters[$param] ?? $a['value']) : $a['value'],
                    'text' => $a['text'], 'source' => $source, 'status' => 'suggested', 'confidence' => $item['confidence'],
                ]);
                if ($param) {
                    $assumed[$param] = true;
                }
            }

            // Supuestos de regla para defaults e inválidos que el intérprete no explicó
            $this->quotes->recordDefaultAssumptions(
                $quote,
                $quoteItem,
                $wi,
                array_merge($clean, array_fill_keys(array_keys($assumed), 'x')),
                array_diff_key($resolved['invalid'], $assumed),
            );
        }

        foreach ($result['unrecognized'] as $u) {
            $this->unrecognized($quote, $u['text'], $u['reason'] ?? null);
        }
        foreach ($result['questions'] as $q) {
            QuoteQuestion::create(['quote_id' => $quote->id, 'text' => $q]);
        }
    }

    private function unrecognized(Quote $quote, string $text, ?string $reason): void
    {
        QuoteUnrecognized::create(['quote_id' => $quote->id, 'text' => $text, 'reason' => $reason]);
    }
}
