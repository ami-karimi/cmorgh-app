<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class MigrationRollbackException extends RuntimeException
{
    /** @param string[] $compensationErrors */
    public function __construct(
        string $message,
        public readonly bool $compensated = false,
        public readonly array $compensationErrors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
