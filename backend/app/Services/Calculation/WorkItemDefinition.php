<?php

namespace App\Services\Calculation;

use App\Models\Trade;
use App\Models\WorkItem;
use App\Services\Formula\FormulaEvaluator;

/**
 * Valida la definición de una partida tipo (parámetros y fórmulas) al guardarla desde el catálogo.
 */
class WorkItemDefinition
{
    public function __construct(private FormulaEvaluator $evaluator)
    {
    }

    /** @return array<int, string> nombres disponibles para las reglas de una partida */
    public function ruleNames(WorkItem $workItem): array
    {
        $names = array_map(fn ($p) => $p['name'], $workItem->parameterDefinitions());
        $constants = array_keys($workItem->trade?->constants ?? []);

        return array_values(array_unique(array_merge($names, $constants, ['quantity'])));
    }

    /**
     * @return array<string, string> errores por campo
     */
    public function validate(array $parameters, string $quantityFormula, ?Trade $trade): array
    {
        $errors = [];
        $constants = array_keys($trade?->constants ?? []);
        $names = [];

        foreach ($parameters as $i => $p) {
            $field = "parameters.{$i}";
            $name = $p['name'] ?? '';
            if (! preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
                $errors["{$field}.name"] = 'El nombre del parámetro debe tener solo minúsculas, números y guion bajo.';

                continue;
            }
            if (in_array($name, $names, true)) {
                $errors["{$field}.name"] = "El parámetro \"{$name}\" está repetido.";
            }
            if (in_array($name, ['quantity', 'true', 'false', 'null', 'and', 'or', 'not', 'in', 'matches'], true) || in_array($name, FormulaEvaluator::FUNCTIONS, true)) {
                $errors["{$field}.name"] = "\"{$name}\" es una palabra reservada.";
            }
            if (! empty($p['derived'])) {
                $check = $this->evaluator->validate($p['derived'], array_merge($names, $constants));
                if (! $check['valid']) {
                    $errors["{$field}.derived"] = "Fórmula de \"{$name}\": {$check['error']}";
                }
            } else {
                if (! in_array($p['type'] ?? null, ParameterResolver::TYPES, true)) {
                    $errors["{$field}.type"] = "Tipo inválido en \"{$name}\".";
                }
                if (($p['type'] ?? null) === 'select' && empty($p['options'])) {
                    $errors["{$field}.options"] = "El parámetro \"{$name}\" necesita opciones.";
                }
            }
            $names[] = $name;
        }

        $check = $this->evaluator->validate($quantityFormula, array_merge($names, $constants));
        if (! $check['valid']) {
            $errors['quantity_formula'] = $check['error'];
        }

        return $errors;
    }
}
