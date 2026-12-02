<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Error de regla de negocio: se devuelve como 422 con un mensaje legible.
 */
class BusinessException extends RuntimeException
{
    public function __construct(string $message, private array $details = [])
    {
        parent::__construct($message);
    }

    public function render()
    {
        return response()->json(['message' => $this->getMessage(), 'details' => $this->details], 422);
    }

    public function report(): bool
    {
        return true; // no se loguea: es un error esperado
    }
}
