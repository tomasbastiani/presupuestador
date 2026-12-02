<?php

namespace App\Services\Interpretation;

use RuntimeException;

class InterpretationException extends RuntimeException
{
    public function __construct(string $message, public bool $retryable = true)
    {
        parent::__construct($message);
    }
}
