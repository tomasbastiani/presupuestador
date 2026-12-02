<?php

/*
| Interpretación de pedidos con IA.
| La IA solo interpreta (partidas, parámetros, supuestos); el sistema calcula todo lo demás.
| Sin ANTHROPIC_API_KEY se usa el driver "fake" (reglas y palabras clave).
*/

return [
    // auto | fake | anthropic
    'driver' => env('AI_DRIVER', 'auto'),

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        // El ID del modelo va en .env (consultar la documentación oficial de Anthropic).
        'model' => env('AI_MODEL'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'version' => env('ANTHROPIC_VERSION', '2026-10-21'),
        'max_tokens' => (int) env('AI_MAX_TOKENS', 8000),
        // low | medium | high | xhigh | max (vacío = default del modelo)
        'effort' => env('AI_EFFORT', 'low'),
        // "default" activa los fallbacks del servidor ante un rechazo (vacío = desactivado)
        'fallbacks' => env('AI_FALLBACKS'),
        'timeout' => (int) env('AI_TIMEOUT', 120),
    ],

    // Precios en USD por millón de tokens, para estimar el costo por presupuesto.
    'pricing' => [
        'input_per_mtok' => env('AI_PRICE_INPUT_PER_MTOK'),
        'output_per_mtok' => env('AI_PRICE_OUTPUT_PER_MTOK'),
    ],

    // Driver fake: problemas frecuentes que no son partidas del catálogo → pregunta sugerida.
    'known_issues' => [
        'humedad' => '¿Las paredes con humedad necesitan tratamiento previo?',
        'grieta' => '¿Las grietas o fisuras necesitan reparación antes de pintar?',
        'fisura' => '¿Las grietas o fisuras necesitan reparación antes de pintar?',
        'revoque' => '¿Hay que reparar revoques antes de empezar?',
        'electric' => '¿Hay que mover o agregar instalación eléctrica?',
        'mueble' => '¿Hay que mover o proteger muebles?',
    ],
];
