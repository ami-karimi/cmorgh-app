<?php

namespace App\Support\Reconciliation;

/** Simple queue snapshot used for usage and speed reconciliation. */
final class PeerQueue
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $target,
        public readonly ?string $maxLimit,
        public readonly int $bytesUp,
        public readonly int $bytesDown,
    ) {}

    public static function fromRouter(array $queue): self
    {
        $bytes = (string) ($queue["bytes"] ?? "0/0");
        $parts = explode("/", $bytes);
        $toInt = fn ($value) => (int) preg_replace("/[^0-9-]/", "", (string) $value);

        return new self(
            id: (string) ($queue[".id"] ?? ""),
            name: (string) ($queue["name"] ?? ""),
            target: (string) ($queue["target"] ?? ""),
            maxLimit: isset($queue["max-limit"]) ? (string) $queue["max-limit"] : null,
            bytesUp: $toInt($parts[0] ?? 0),
            bytesDown: $toInt($parts[1] ?? 0),
        );
    }
}

