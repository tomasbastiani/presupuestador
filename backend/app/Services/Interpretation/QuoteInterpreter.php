<?php

namespace App\Services\Interpretation;

/**
 * Convierte el pedido del cliente en partidas + parámetros + supuestos.
 * NUNCA calcula cantidades, horas, precios ni totales.
 */
interface QuoteInterpreter
{
    /**
     * @param  array<int, array>  $catalog  partidas activas (ver CatalogContext)
     * @return array{items: array, unrecognized: array, questions: array, meta: array}
     *
     * @throws InterpretationException si la respuesta no es válida
     */
    public function interpret(string $text, array $catalog): array;

    public function name(): string;
}
