<?php

namespace App\Exceptions;

use RuntimeException;

class TokenUnavailableException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $reason = 'invalid',
        public readonly int $statusCode = 422,
    ) {
        parent::__construct($message);
    }
}
