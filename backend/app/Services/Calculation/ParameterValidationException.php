<?php

namespace App\Services\Calculation;

use RuntimeException;

class ParameterValidationException extends RuntimeException
{
    /** @param  array<string, string>  $errors */
    public function __construct(public array $errors)
    {
        parent::__construct('Los parámetros de la partida no son válidos.');
    }

    public function render()
    {
        $errors = [];
        foreach ($this->errors as $name => $message) {
            $errors['parameters.'.$name] = [$message];
        }

        return response()->json(['message' => reset($this->errors) ?: $this->getMessage(), 'errors' => $errors], 422);
    }

    public function report(): bool
    {
        return true;
    }
}
