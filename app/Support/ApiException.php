<?php

namespace App\Support;

use Exception;
use Throwable;

class ApiException extends Exception
{
    /**
     * @param  array<string, mixed>|null  $details
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly ?array $details = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /**
     * @param  array<string, mixed>|null  $details
     */
    public static function conflict(string $message = 'Conflit détecté.', ?array $details = null): self
    {
        return new self(
            errorCode: 'CONFLICT',
            message: $message,
            status: 409,
            details: $details,
        );
    }
}

