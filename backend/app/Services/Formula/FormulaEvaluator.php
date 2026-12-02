<?php

namespace App\Services\Formula;

use App\Support\Dec;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\ExpressionLanguage\Node\ArgumentsNode;
use Symfony\Component\ExpressionLanguage\Node\BinaryNode;
use Symfony\Component\ExpressionLanguage\Node\ConditionalNode;
use Symfony\Component\ExpressionLanguage\Node\ConstantNode;
use Symfony\Component\ExpressionLanguage\Node\FunctionNode;
use Symfony\Component\ExpressionLanguage\Node\NameNode;
use Symfony\Component\ExpressionLanguage\Node\Node;
use Symfony\Component\ExpressionLanguage\Node\UnaryNode;
use Symfony\Component\ExpressionLanguage\SyntaxError;

/**
 * Evaluador seguro de fórmulas.
 *
 * symfony/expression-language solo se usa para PARSEAR la expresión a un árbol (AST).
 * El árbol se recorre acá con aritmética decimal (brick/math), permitiendo únicamente:
 * números, variables, + - * / % **, comparaciones, and/or/not, ternario y las funciones
 * ceil, floor, round, max, min. Cualquier otro nodo (acceso a métodos/propiedades,
 * arrays, regex, concatenación, rangos) se rechaza. No se usa eval() en ningún caso.
 */
class FormulaEvaluator
{
    public const FUNCTIONS = ['ceil', 'floor', 'round', 'max', 'min'];

    private const MAX_LENGTH = 500;

    private ExpressionLanguage $language;

    /** @var array<string, Node> */
    private array $cache = [];

    public function __construct()
    {
        $this->language = new ExpressionLanguage();
        foreach (self::FUNCTIONS as $fn) {
            // Solo se registran para que el parser las acepte; nunca se ejecutan por Symfony.
            $this->language->register(
                $fn,
                static fn () => throw new FormulaException('Compilación deshabilitada.'),
                static fn () => throw new FormulaException('Evaluación nativa deshabilitada.')
            );
        }
    }

    /**
     * Evalúa una expresión y devuelve BigDecimal o bool.
     *
     * @param  array<string, mixed>  $variables
     */
    public function evaluate(string $expression, array $variables): BigDecimal|bool|string
    {
        $vars = $this->normalizeVariables($variables);
        $node = $this->parse($expression, array_keys($vars));

        return $this->evalNode($node, $vars);
    }

    /** @param  array<string, mixed>  $variables */
    public function evaluateNumber(string $expression, array $variables): BigDecimal
    {
        $result = $this->evaluate($expression, $variables);
        if (! $result instanceof BigDecimal) {
            throw new FormulaException("La fórmula \"{$expression}\" no devuelve un número.");
        }

        return $result;
    }

    /** @param  array<string, mixed>  $variables */
    public function evaluateBool(string $expression, array $variables): bool
    {
        $result = $this->evaluate($expression, $variables);
        if (is_bool($result)) {
            return $result;
        }
        if ($result instanceof BigDecimal) {
            return ! $result->isZero();
        }

        throw new FormulaException("La condición \"{$expression}\" no devuelve verdadero/falso.");
    }

    /**
     * Valida sintaxis y variables sin evaluar.
     *
     * @param  array<int, string>  $allowedNames
     * @return array{valid: bool, error: ?string, variables: array<int, string>}
     */
    public function validate(string $expression, array $allowedNames): array
    {
        try {
            $node = $this->parse($expression, $allowedNames);
            $used = [];
            $this->collectNames($node, $used);

            return ['valid' => true, 'error' => null, 'variables' => array_values(array_unique($used))];
        } catch (FormulaException $e) {
            return ['valid' => false, 'error' => $e->getMessage(), 'variables' => []];
        }
    }

    /** @param  array<int, string>  $names */
    public function parse(string $expression, array $names): Node
    {
        $expression = trim($expression);
        if ($expression === '') {
            throw new FormulaException('La fórmula está vacía.');
        }
        if (mb_strlen($expression) > self::MAX_LENGTH) {
            throw new FormulaException('La fórmula es demasiado larga.');
        }

        sort($names);
        $key = $expression.'|'.implode(',', $names);
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        try {
            $node = $this->language->parse($expression, $names)->getNodes();
        } catch (SyntaxError $e) {
            throw new FormulaException($this->translateSyntaxError($e->getMessage()));
        }

        $this->assertAllowed($node);

        return $this->cache[$key] = $node;
    }

    /** @param  array<string, mixed>  $variables */
    private function normalizeVariables(array $variables): array
    {
        $out = [];
        foreach ($variables as $name => $value) {
            if (! is_string($name) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
                continue;
            }
            if (is_bool($value) || $value instanceof BigDecimal) {
                $out[$name] = $value;
            } elseif ($value === null) {
                $out[$name] = null;
            } elseif (Dec::isNumeric($value)) {
                $out[$name] = Dec::of($value);
            } elseif (is_string($value)) {
                $lower = strtolower(trim($value));
                $out[$name] = match ($lower) {
                    'true', 'si', 'sí' => true,
                    'false', 'no' => false,
                    default => $value,
                };
            }
        }

        return $out;
    }

    private function assertAllowed(Node $node): void
    {
        $allowed = [Node::class, ConstantNode::class, NameNode::class, BinaryNode::class, UnaryNode::class, FunctionNode::class, ArgumentsNode::class, ConditionalNode::class];
        if (! in_array(get_class($node), $allowed, true)) {
            throw new FormulaException('La fórmula contiene una construcción no permitida.');
        }
        if ($node instanceof ConstantNode && ! (is_int($node->attributes['value']) || is_float($node->attributes['value']) || is_bool($node->attributes['value']) || is_string($node->attributes['value']) || $node->attributes['value'] === null)) {
            throw new FormulaException('La fórmula contiene un valor no permitido.');
        }
        if ($node instanceof ConstantNode && ! empty($node->attributes['is_identifier'])) {
            throw new FormulaException('La fórmula contiene una construcción no permitida.');
        }
        if ($node instanceof BinaryNode && in_array($node->attributes['operator'], ['~', '..', 'matches', 'in', 'not in', 'contains', 'starts with', 'ends with'], true)) {
            throw new FormulaException("Operador no permitido: {$node->attributes['operator']}");
        }
        if ($node instanceof FunctionNode && ! in_array($node->attributes['name'], self::FUNCTIONS, true)) {
            throw new FormulaException("Función no permitida: {$node->attributes['name']}");
        }
        foreach ($node->nodes as $child) {
            if ($child instanceof Node) {
                $this->assertAllowed($child);
            }
        }
    }

    private function evalNode(Node $node, array $vars): BigDecimal|bool|string|null
    {
        if ($node instanceof ConstantNode) {
            $v = $node->attributes['value'];

            return is_bool($v) || is_string($v) || $v === null ? $v : Dec::of($v);
        }

        if ($node instanceof NameNode) {
            $name = $node->attributes['name'];
            if (! array_key_exists($name, $vars)) {
                throw new FormulaException("Falta el valor de la variable \"{$name}\".");
            }
            if ($vars[$name] === null) {
                throw new FormulaException("La variable \"{$name}\" no tiene valor.");
            }

            return $vars[$name];
        }

        if ($node instanceof UnaryNode) {
            $value = $this->evalNode($node->nodes['node'], $vars);

            return match ($node->attributes['operator']) {
                '-' => $this->num($value)->negated(),
                '+' => $this->num($value),
                'not', '!' => ! $this->bool($value),
                default => throw new FormulaException('Operador no permitido.'),
            };
        }

        if ($node instanceof ConditionalNode) {
            return $this->bool($this->evalNode($node->nodes['expr1'], $vars))
                ? $this->evalNode($node->nodes['expr2'], $vars)
                : $this->evalNode($node->nodes['expr3'], $vars);
        }

        if ($node instanceof FunctionNode) {
            $args = array_map(fn (Node $n) => $this->num($this->evalNode($n, $vars)), array_values($node->nodes['arguments']->nodes));

            return $this->callFunction($node->attributes['name'], $args);
        }

        if ($node instanceof BinaryNode) {
            $op = $node->attributes['operator'];

            if (in_array($op, ['and', '&&'], true)) {
                return $this->bool($this->evalNode($node->nodes['left'], $vars)) && $this->bool($this->evalNode($node->nodes['right'], $vars));
            }
            if (in_array($op, ['or', '||'], true)) {
                return $this->bool($this->evalNode($node->nodes['left'], $vars)) || $this->bool($this->evalNode($node->nodes['right'], $vars));
            }

            $left = $this->evalNode($node->nodes['left'], $vars);
            $right = $this->evalNode($node->nodes['right'], $vars);

            switch ($op) {
                case '+': return $this->num($left)->plus($this->num($right));
                case '-': return $this->num($left)->minus($this->num($right));
                case '*': return $this->num($left)->multipliedBy($this->num($right));
                case '/':
                    if ($this->num($right)->isZero()) {
                        throw new FormulaException('División por cero.');
                    }

                    return Dec::div($this->num($left), $this->num($right));
                case '%':
                    if ($this->num($right)->isZero()) {
                        throw new FormulaException('División por cero.');
                    }

                    return $this->num($left)->remainder($this->num($right));
                case '**':
                    $exp = $this->num($right);
                    if (! $exp->isEqualTo($exp->toScale(0, RoundingMode::DOWN)) || $exp->isNegative() || $exp->isGreaterThan(10)) {
                        throw new FormulaException('Solo se permiten potencias enteras entre 0 y 10.');
                    }

                    return $this->num($left)->power($exp->toInt());
                case '==':
                case '===':
                    return $this->equals($left, $right);
                case '!=':
                case '!==':
                    return ! $this->equals($left, $right);
                case '<': return $this->num($left)->isLessThan($this->num($right));
                case '<=': return $this->num($left)->isLessThanOrEqualTo($this->num($right));
                case '>': return $this->num($left)->isGreaterThan($this->num($right));
                case '>=': return $this->num($left)->isGreaterThanOrEqualTo($this->num($right));
            }

            throw new FormulaException("Operador no permitido: {$op}");
        }

        throw new FormulaException('La fórmula contiene una construcción no permitida.');
    }

    /** @param  array<int, BigDecimal>  $args */
    private function callFunction(string $name, array $args): BigDecimal
    {
        $count = count($args);

        switch ($name) {
            case 'ceil':
            case 'floor':
                if ($count !== 1) {
                    throw new FormulaException("{$name}() recibe un argumento.");
                }

                return $args[0]->toScale(0, $name === 'ceil' ? RoundingMode::CEILING : RoundingMode::FLOOR);
            case 'round':
                if ($count < 1 || $count > 2) {
                    throw new FormulaException('round() recibe uno o dos argumentos.');
                }
                $decimals = $count === 2 ? $args[1]->toInt() : 0;
                if ($decimals < 0 || $decimals > 6) {
                    throw new FormulaException('round() admite entre 0 y 6 decimales.');
                }

                return $args[0]->toScale($decimals, RoundingMode::HALF_UP);
            case 'max':
            case 'min':
                if ($count < 1) {
                    throw new FormulaException("{$name}() necesita al menos un argumento.");
                }
                $result = $args[0];
                foreach ($args as $a) {
                    $result = $name === 'max' ? ($a->isGreaterThan($result) ? $a : $result) : ($a->isLessThan($result) ? $a : $result);
                }

                return $result;
        }

        throw new FormulaException("Función no permitida: {$name}");
    }

    private function num(mixed $value): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }
        if (is_bool($value)) {
            return BigDecimal::of($value ? 1 : 0);
        }
        if (is_string($value) && Dec::isNumeric($value)) {
            return Dec::of($value);
        }

        throw new FormulaException('Se esperaba un número en la fórmula.');
    }

    private function bool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value instanceof BigDecimal) {
            return ! $value->isZero();
        }

        return $value !== null && $value !== '';
    }

    private function equals(mixed $a, mixed $b): bool
    {
        if (is_bool($a) || is_bool($b)) {
            return $this->bool($a) === $this->bool($b);
        }
        if ($a instanceof BigDecimal && $b instanceof BigDecimal) {
            return $a->isEqualTo($b);
        }
        if (($a instanceof BigDecimal || $b instanceof BigDecimal) && Dec::isNumeric((string) $a) && Dec::isNumeric((string) $b)) {
            return Dec::of((string) $a)->isEqualTo(Dec::of((string) $b));
        }

        return (string) $a === (string) $b;
    }

    private function collectNames(Node $node, array &$names): void
    {
        if ($node instanceof NameNode) {
            $names[] = $node->attributes['name'];
        }
        foreach ($node->nodes as $child) {
            if ($child instanceof Node) {
                $this->collectNames($child, $names);
            }
        }
    }

    private function translateSyntaxError(string $message): string
    {
        if (preg_match('/Variable "([^"]+)" is not valid/', $message, $m)) {
            return "Variable desconocida: \"{$m[1]}\".";
        }
        if (preg_match('/The function "([^"]+)" does not exist/', $message, $m)) {
            return "Función no permitida: {$m[1]}";
        }
        if (str_contains($message, 'Unexpected end of expression')) {
            return 'La fórmula está incompleta.';
        }
        if (preg_match('/around position (\d+)/', $message, $m)) {
            return 'Error de sintaxis cerca de la posición '.((int) $m[1] + 1).'.';
        }

        return 'Error de sintaxis en la fórmula.';
    }
}
