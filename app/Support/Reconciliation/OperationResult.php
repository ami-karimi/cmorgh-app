<?php

namespace App\Support\Reconciliation;

final class OperationResult
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public readonly bool $ok,
        public readonly string $message,
        public readonly array $data = [],
        public readonly ?string $error = null,
        public readonly bool $stateChanged = false,
    ) {}

    public static function ok(string $message, array $data = [], bool $stateChanged = true): self
    {
        return new self(true, $message, $data, null, $stateChanged);
    }

    public static function failure(string $message, ?string $error = null, bool $stateChanged = false): self
    {
        return new self(false, $message, [], $error ?? $message, $stateChanged);
    }
}

