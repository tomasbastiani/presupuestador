<?php

namespace App\Services\Calculation;

use App\Services\Formula\FormulaEvaluator;
use App\Services\Formula\FormulaException;
use App\Support\Dec;
use Brick\Math\BigDecimal;

/**
 * Completa, convierte y valida los parámetros de una partida según su definición
 * (work_items.parameters): defaults (número o nombre de constante del rubro),
 * tipos, mínimos/máximos, opciones y parámetros derivados.
 */
class ParameterResolver
{
    public const TYPES = ['number', 'integer', 'boolean', 'select'];

    public function __construct(private FormulaEvaluator $evaluator)
    {
    }

    /**
     * @param  array<int, array>  $definitions
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $constants
     * Devuelve:
     * - values: valores normalizados (números como string canónico, bool)
     * - defaults_used: parámetros que se completaron con su default
     * - invalid: parámetros con valor inválido reemplazados por el default (si $fallbackToDefault)
     * - errors: errores que impiden calcular
     * @return array{values: array<string, mixed>, defaults_used: array<string, mixed>, invalid: array<string, string>, errors: array<string, string>}
     */
    public function resolve(array $definitions, array $input, array $constants, bool $fallbackToDefault = false): array
    {
        $values = [];
        $defaultsUsed = [];
        $invalid = [];
        $errors = [];

        foreach ($definitions as $def) {
            $name = $def['name'];
            if (! empty($def['derived'])) {
                continue;
            }
            $raw = $input[$name] ?? null;
            $hasValue = ! ($raw === null || $raw === '');

            if ($hasValue) {
                $error = null;
                $value = $this->coerce($def, $raw, $error);
                if ($error === null) {
                    $values[$name] = $value;

                    continue;
                }
                if (! $fallbackToDefault) {
                    $errors[$name] = $error;

                    continue;
                }
                $invalid[$name] = $error;
            }

            $default = $this->defaultValue($def, $constants);
            if ($default === null) {
                if ($def['required'] ?? false) {
                    $errors[$name] = 'Falta '.mb_strtolower($def['label'] ?? $name).'.';
                }
                $values[$name] = ($def['type'] ?? null) === 'boolean' ? false : null;

                continue;
            }
            $values[$name] = $default;
            $defaultsUsed[$name] = $default;
        }

        // Derivados, en el orden de definición
        foreach ($definitions as $def) {
            if (empty($def['derived'])) {
                continue;
            }
            $name = $def['name'];
            try {
                $result = $this->evaluator->evaluate($def['derived'], array_merge($constants, array_filter($values, fn ($v) => $v !== null)));
                $values[$name] = $result instanceof BigDecimal ? Dec::plain($result) : $result;
            } catch (FormulaException $e) {
                $values[$name] = null;
                if (empty($errors)) {
                    $errors[$name] = 'No se pudo calcular '.mb_strtolower($def['label'] ?? $name).': '.$e->getMessage();
                }
            }
        }

        return ['values' => $values, 'defaults_used' => $defaultsUsed, 'invalid' => $invalid, 'errors' => $errors];
    }

    public function defaultValue(array $def, array $constants): mixed
    {
        $default = $def['default'] ?? null;
        if ($default === null || $default === '') {
            return null;
        }
        if (is_string($default) && ! Dec::isNumeric($default) && array_key_exists($default, $constants)) {
            $default = $constants[$default];
        }
        $error = null;
        $value = $this->coerce($def, $default, $error);

        return $error === null ? $value : null;
    }

    /**
     * Convierte un valor según el tipo del parámetro. Deja $error con el motivo si es inválido.
     */
    public function coerce(array $def, mixed $raw, ?string &$error): mixed
    {
        $type = $def['type'] ?? 'number';
        $label = $def['label'] ?? $def['name'];

        if ($type === 'boolean') {
            if (is_bool($raw)) {
                return $raw;
            }
            $s = is_string($raw) ? mb_strtolower(trim($raw)) : $raw;
            if (in_array($s, [1, '1', 'true', 'si', 'sí', 'yes'], true)) {
                return true;
            }
            if (in_array($s, [0, '0', 'false', 'no'], true)) {
                return false;
            }
            $error = "{$label}: se esperaba sí o no.";

            return null;
        }

        if ($type === 'select') {
            foreach ($def['options'] ?? [] as $opt) {
                $v = is_array($opt) ? ($opt['value'] ?? null) : $opt;
                if ((string) $v === (string) $raw || (Dec::isNumeric($v) && Dec::isNumeric($raw) && Dec::of($v)->isEqualTo(Dec::of($raw)))) {
                    return Dec::isNumeric($v) ? Dec::plain($v) : $v;
                }
            }
            $error = "{$label}: opción inválida.";

            return null;
        }

        if (is_bool($raw) || ! Dec::isNumeric($raw)) {
            $error = "{$label}: debe ser un número.";

            return null;
        }
        $n = Dec::of($raw);
        if ($type === 'integer' && ! $n->isEqualTo($n->toScale(0, \Brick\Math\RoundingMode::DOWN))) {
            $error = "{$label}: debe ser un número entero.";

            return null;
        }
        if (isset($def['min']) && $def['min'] !== null && $n->isLessThan(Dec::of($def['min']))) {
            $error = "{$label}: el mínimo es ".Dec::fmt($def['min'], 4).'.';

            return null;
        }
        if (isset($def['max']) && $def['max'] !== null && $n->isGreaterThan(Dec::of($def['max']))) {
            $error = "{$label}: el máximo es ".Dec::fmt($def['max'], 4).'.';

            return null;
        }

        return Dec::plain($n);
    }
}
