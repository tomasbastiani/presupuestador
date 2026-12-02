<?php

namespace App\Services\Interpretation;

/**
 * Esquema JSON de la salida de la IA y validación estructural.
 * Los parámetros viajan como lista {name, value} (value como texto) para que el esquema sea estricto.
 */
class ResultSchema
{
    public static function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['items', 'unrecognized', 'questions'],
            'properties' => [
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['work_item_code', 'description', 'parameters', 'confidence', 'assumptions'],
                        'properties' => [
                            'work_item_code' => ['type' => 'string'],
                            'description' => ['type' => 'string'],
                            'parameters' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'additionalProperties' => false,
                                    'required' => ['name', 'value'],
                                    'properties' => ['name' => ['type' => 'string'], 'value' => ['type' => 'string']],
                                ],
                            ],
                            'confidence' => ['type' => 'number'],
                            'assumptions' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'additionalProperties' => false,
                                    'required' => ['parameter', 'value', 'text'],
                                    'properties' => [
                                        'parameter' => ['type' => 'string'],
                                        'value' => ['type' => 'string'],
                                        'text' => ['type' => 'string'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'unrecognized' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['text', 'reason'],
                        'properties' => ['text' => ['type' => 'string'], 'reason' => ['type' => 'string']],
                    ],
                ],
                'questions' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
        ];
    }

    /**
     * Valida y normaliza la respuesta decodificada. Acepta parámetros como lista {name,value}
     * o como objeto {nombre: valor}. Ignora cualquier otra clave (precios, cantidades, totales…).
     *
     * @throws InterpretationException
     */
    public static function normalize(mixed $data): array
    {
        if (! is_array($data) || ! isset($data['items']) || ! is_array($data['items'])) {
            throw new InterpretationException('La respuesta no tiene la lista "items".');
        }
        $items = [];
        foreach ($data['items'] as $i => $item) {
            if (! is_array($item) || ! isset($item['work_item_code']) || ! is_string($item['work_item_code'])) {
                throw new InterpretationException("El ítem {$i} no tiene work_item_code.");
            }
            $params = [];
            $raw = $item['parameters'] ?? [];
            if (! is_array($raw)) {
                throw new InterpretationException("Los parámetros del ítem {$i} no son válidos.");
            }
            foreach ($raw as $k => $v) {
                if (is_array($v) && isset($v['name'])) {
                    $params[(string) $v['name']] = $v['value'] ?? null;
                } elseif (is_string($k)) {
                    $params[$k] = is_scalar($v) || $v === null ? $v : null;
                }
            }
            $assumptions = [];
            foreach ((array) ($item['assumptions'] ?? []) as $a) {
                if (is_array($a) && ! empty($a['text']) && is_string($a['text'])) {
                    $assumptions[] = [
                        'parameter' => isset($a['parameter']) && $a['parameter'] !== '' ? (string) $a['parameter'] : null,
                        'value' => isset($a['value']) && is_scalar($a['value']) ? (string) $a['value'] : null,
                        'text' => mb_substr($a['text'], 0, 500),
                    ];
                }
            }
            $confidence = $item['confidence'] ?? null;
            $items[] = [
                'work_item_code' => $item['work_item_code'],
                'description' => is_string($item['description'] ?? null) ? mb_substr($item['description'], 0, 300) : '',
                'parameters' => $params,
                'confidence' => is_numeric($confidence) ? max(0, min(1, (float) $confidence)) : null,
                'assumptions' => $assumptions,
            ];
        }

        $unrecognized = [];
        foreach ((array) ($data['unrecognized'] ?? []) as $u) {
            if (is_array($u) && ! empty($u['text'])) {
                $unrecognized[] = ['text' => mb_substr((string) $u['text'], 0, 500), 'reason' => mb_substr((string) ($u['reason'] ?? ''), 0, 500)];
            }
        }
        $questions = [];
        foreach ((array) ($data['questions'] ?? []) as $q) {
            if (is_string($q) && trim($q) !== '') {
                $questions[] = mb_substr(trim($q), 0, 500);
            }
        }

        return ['items' => $items, 'unrecognized' => $unrecognized, 'questions' => $questions];
    }
}
