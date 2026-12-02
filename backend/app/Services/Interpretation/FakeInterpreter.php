<?php

namespace App\Services\Interpretation;

use App\Support\Dec;

/**
 * Driver "fake": intérprete sin IA basado en reglas y palabras clave. Es genérico: todo sale de los
 * datos del catálogo (keywords de partidas, definición de parámetros y constantes del rubro).
 *
 * Palabras clave de una partida:
 *  - "palabra" o "frase": disparador (alcanza con que aparezca una; se compara por prefijo: "pared" ⊂ "paredes").
 *  - "+a|b|c": requisito (en la misma oración tiene que aparecer alguna de las alternativas).
 *
 * Detecta medidas "NN m2 / m²" (y "cubiertos"), "A x B" / "A por B", "N m de largo", "alto 2,60",
 * "N manos", "ambas caras", booleanos por las keywords del parámetro ("con lana de vidrio") y "sin …".
 */
class FakeInterpreter implements QuoteInterpreter
{
    private const N = '(\d+(?:[.,]\d+)?)';

    private const WORD_NUMBERS = ['un' => 1, 'una' => 1, 'uno' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5];

    public function name(): string
    {
        return 'fake';
    }

    public function interpret(string $text, array $catalog): array
    {
        $items = [];
        $unrecognized = [];
        $questions = [];

        foreach ($this->segments($text) as $original) {
            $seg = $this->normalize($original);
            if (mb_strlen(trim($seg)) < 3) {
                continue;
            }
            $matched = array_values(array_filter($catalog, fn ($w) => $this->matches($w, $seg)));
            // En el orden en que aparecen en el texto
            usort($matched, fn ($a, $b) => $this->position($a, $seg) <=> $this->position($b, $seg));

            foreach ($this->knownIssues($seg) as $q) {
                $questions[] = $q;
            }

            if (! $matched) {
                if (str_word_count($seg) >= 2) {
                    $unrecognized[] = ['text' => $original, 'reason' => 'No hay una partida del catálogo que coincida con esto.'];
                    if (! $this->knownIssues($seg)) {
                        $questions[] = "¿Podés dar más detalle sobre «{$original}»?";
                    }
                }

                continue;
            }

            $measures = $this->measures($seg);
            foreach ($matched as $w) {
                $item = $this->buildItem($w, $seg, $measures);
                if (isset($item['missing'])) {
                    $unrecognized[] = ['text' => $original, 'reason' => "{$w['name']}: falta {$item['missing']}."];
                    $questions[] = "¿Cuál es {$item['missing']} para «{$w['name']}»?";

                    continue;
                }
                $items[] = $item;
            }
        }

        return [
            'items' => $items,
            'unrecognized' => $unrecognized,
            'questions' => array_values(array_unique($questions)),
            'meta' => ['driver' => 'fake', 'model' => null, 'tokens_in' => null, 'tokens_out' => null, 'cost_usd' => null],
        ];
    }

    /** @return array<int, string> oraciones del texto original */
    public function segments(string $text): array
    {
        $parts = preg_split('/(?<!\d)[.;]|[.;](?!\d)|\R/u', $text) ?: [];

        return array_values(array_filter(array_map(fn ($p) => trim($p, " \t,"), $parts), fn ($p) => $p !== ''));
    }

    public function normalize(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'à' => 'a', 'è' => 'e']);

        return preg_replace('/\s+/u', ' ', $s);
    }

    private function phraseRegex(string $phrase): string
    {
        $words = array_filter(explode(' ', $this->normalize(trim($phrase))));
        $parts = array_map(fn ($w) => '\b'.preg_quote($w, '/').'\w*', $words);

        return '/'.implode('\s+', $parts).'/u';
    }

    private function hasPhrase(string $seg, string $phrase): bool
    {
        return trim($phrase) !== '' && preg_match($this->phraseRegex($phrase), $seg) === 1;
    }

    /** La partida coincide si aparece algún disparador y se cumplen todos los requisitos "+a|b". */
    public function matches(array $workItem, string $seg): bool
    {
        $triggered = false;
        foreach ($workItem['keywords'] ?? [] as $kw) {
            if (str_starts_with($kw, '+')) {
                $alts = explode('|', substr($kw, 1));
                if (! collect($alts)->contains(fn ($a) => $this->hasPhrase($seg, $a))) {
                    return false;
                }
            } elseif (! $triggered && $this->hasPhrase($seg, $kw)) {
                $triggered = true;
            }
        }

        return $triggered;
    }

    /** Posición de la primera palabra disparadora en la oración. */
    private function position(array $workItem, string $seg): int
    {
        $min = PHP_INT_MAX;
        foreach ($workItem['keywords'] ?? [] as $kw) {
            if (! str_starts_with($kw, '+') && preg_match($this->phraseRegex($kw), $seg, $m, PREG_OFFSET_CAPTURE)) {
                $min = min($min, $m[0][1]);
            }
        }

        return $min;
    }

    private function knownIssues(string $seg): array
    {
        $out = [];
        foreach (config('ai.known_issues', []) as $kw => $question) {
            if ($this->hasPhrase($seg, $kw)) {
                $out[] = $question;
            }
        }

        return array_values(array_unique($out));
    }

    /** Medidas sueltas de la oración. */
    public function measures(string $seg): array
    {
        $n = self::N;
        $areas = [];
        if (preg_match_all("/{$n}\s*(?:m2|m²|mts2|mt2|metros cuadrados|metros2)(\s*(?:cubiert\w*|de superficie cubierta))?/u", $seg, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $areas[] = ['value' => Dec::plain($x[1]), 'covered' => ! empty($x[2])];
            }
        }
        $pair = null;
        if (preg_match("/{$n}\s*(?:m|mts|metros)?\s*(?:x|×|por)\s*{$n}(?!\s*(?:m2|m²))/u", $seg, $m)) {
            $pair = [Dec::plain($m[1]), Dec::plain($m[2])];
        }
        $linear = null;
        if (preg_match("/{$n}\s*(?:ml|metros lineales|m lineales|mts lineales)\b/u", $seg, $m)) {
            $linear = Dec::plain($m[1]);
        }

        return ['areas' => $areas, 'pair' => $pair, 'linear' => $linear];
    }

    private function buildItem(array $w, string $seg, array $measures): array
    {
        $n = self::N;
        $defs = array_values(array_filter($w['parameters'], fn ($p) => empty($p['derived'])));
        $params = [];
        $assumptions = [];

        foreach ($defs as $p) {
            $name = $p['name'];
            $type = $p['type'] ?? 'number';
            $pName = preg_quote($this->normalize($name), '/');

            if ($type === 'boolean') {
                foreach (array_merge([$name], $p['keywords'] ?? []) as $kw) {
                    if ($this->hasPhrase($seg, $kw)) {
                        $params[$name] = $this->hasPhrase($seg, 'sin '.$kw) ? 'false' : 'true';
                        break;
                    }
                }

                continue;
            }

            if ($type === 'select') {
                $values = array_map(fn ($o) => (string) ($o['value'] ?? ''), $p['options'] ?? []);
                if (preg_match("/\b(?:ambas|ambos|las dos|los dos)\s+{$pName}/u", $seg) && $values) {
                    $params[$name] = (string) max(array_map(fn ($v) => Dec::isNumeric($v) ? (float) $v : 0, $values));
                } elseif (preg_match('/\b('.self::N.'|'.implode('|', array_keys(self::WORD_NUMBERS)).")\s+{$pName}/u", $seg, $m)) {
                    $v = self::WORD_NUMBERS[$m[1]] ?? Dec::plain($m[1]);
                    if (in_array((string) $v, $values, true)) {
                        $params[$name] = (string) $v;
                    }
                }

                continue;
            }

            // Numéricos rotulados: "4 m de largo", "alto 2,60", "2 manos"
            if (preg_match("/{$n}\s*(?:m|mts|metros|ml)?\s+de\s+{$pName}\b/u", $seg, $m)
                || preg_match("/\b{$pName}\s*(?:de|:|=)?\s*{$n}/u", $seg, $m)) {
                $params[$name] = Dec::plain($m[1]);
            } elseif ($type === 'integer' && preg_match('/\b('.self::N.'|'.implode('|', array_keys(self::WORD_NUMBERS)).")\s+{$pName}/u", $seg, $m)) {
                $params[$name] = (string) (self::WORD_NUMBERS[$m[1]] ?? Dec::plain($m[1]));
            }
        }

        // "A x B": largo/ancho/alto que falten, o superficie = A × B
        if ($measures['pair']) {
            [$a, $b] = $measures['pair'];
            $dims = array_values(array_filter($defs, fn ($p) => in_array($p['name'], ['largo', 'ancho', 'alto'], true) && ! isset($params[$p['name']])));
            if (count($dims) >= 2) {
                $params[$dims[0]['name']] = $a;
                $params[$dims[1]['name']] = $b;
            } elseif ($this->hasDef($defs, 'area') && ! isset($params['area'])) {
                $params['area'] = Dec::plain(Dec::of($a)->multipliedBy(Dec::of($b)));
                $def = $this->def($defs, 'area');
                $assumptions[] = ['parameter' => 'area', 'value' => $params['area'],
                    'text' => 'Tomé '.mb_strtolower($def['label'] ?? 'la superficie').' = '.Dec::fmt($a).' × '.Dec::fmt($b).' = '.Dec::fmt($params['area']).' m².'];
            }
        }

        // Superficie: explícita, o derivada de la superficie cubierta con el factor del parámetro
        foreach ($defs as $p) {
            if (isset($params[$p['name']])) {
                continue;
            }
            $unit = $p['unit'] ?? null;
            if ($unit === 'm2') {
                $explicit = collect($measures['areas'])->firstWhere('covered', false);
                $covered = collect($measures['areas'])->firstWhere('covered', true);
                if ($explicit) {
                    $params[$p['name']] = $explicit['value'];
                } elseif ($covered && isset($p['covered_area_factor'])) {
                    $factor = $p['covered_area_factor'];
                    if (is_string($factor) && ! Dec::isNumeric($factor)) {
                        $factor = $w['constants'][$factor] ?? 1;
                    }
                    $value = Dec::plain(Dec::of($covered['value'])->multipliedBy(Dec::of($factor)));
                    $params[$p['name']] = $value;
                    $label = mb_strtolower($p['label'] ?? $p['name']);
                    $assumptions[] = ['parameter' => $p['name'], 'value' => $value, 'text' => Dec::of($factor)->isEqualTo(1)
                        ? "Asumí {$label} = superficie cubierta ({$this->m2($covered['value'])}), porque no se informó la medida."
                        : 'Asumí '.$label.' = '.Dec::fmt($factor).' × '.$this->m2($covered['value']).' de superficie cubierta = '.$this->m2($value).', porque no se informó la medida.'];
                } elseif ($covered) {
                    $params[$p['name']] = $covered['value'];
                }
            } elseif ($unit === 'ml' && $measures['linear']) {
                $params[$p['name']] = $measures['linear'];
            }
        }

        foreach ($defs as $p) {
            $hasDefault = isset($p['default']) && $p['default'] !== '' && $p['default'] !== null;
            if (($p['required'] ?? false) && ! isset($params[$p['name']]) && ! $hasDefault) {
                return ['missing' => mb_strtolower($p['label'] ?? $p['name'])];
            }
        }

        return [
            'work_item_code' => $w['code'],
            'description' => $w['name'],
            'parameters' => $params,
            'confidence' => 0.6,
            'assumptions' => $assumptions,
        ];
    }

    private function m2(string $v): string
    {
        return Dec::fmt($v).' m²';
    }

    private function hasDef(array $defs, string $name): bool
    {
        return $this->def($defs, $name) !== null;
    }

    private function def(array $defs, string $name): ?array
    {
        foreach ($defs as $d) {
            if ($d['name'] === $name) {
                return $d;
            }
        }

        return null;
    }
}
