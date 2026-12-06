<?php

namespace App\Support\Reconciliation;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Normalised, secret-free view of one WireGuard peer as reported by RouterOS. */
final class ServerPeer
{
    public function __construct(
        public readonly string $id,
        public readonly string $interface,
        public readonly ?string $publicKey,
        public readonly string $allowedAddress,
        public readonly array $allowedIps,
        public readonly bool $disabled,
        public readonly ?string $comment,
        public readonly ?string $lastHandshakeRaw,
        public readonly ?string $endpoint,
        public readonly int $rx,
        public readonly int $tx,
        public readonly array $safe = [],
    ) {}

    /** @param array<string, mixed> $peer */
    public static function fromRouter(array $peer): self
    {
        $allowed = (string) ($peer["allowed-address"] ?? "");
        $ips = array_values(array_filter(array_map(
            fn (string $part) => trim(explode("/", trim($part), 2)[0]),
            preg_split("/,/", $allowed) ?: []
        )));

        return new self(
            id: (string) ($peer[".id"] ?? $peer["id"] ?? ""),
            interface: (string) ($peer["interface"] ?? ""),
            publicKey: isset($peer["public-key"]) && $peer["public-key"] !== "" ? (string) $peer["public-key"] : null,
            allowedAddress: $allowed,
            allowedIps: $ips,
            disabled: self::bool($peer["disabled"] ?? false),
            comment: isset($peer["comment"]) ? trim((string) $peer["comment"]) : null,
            lastHandshakeRaw: isset($peer["last-handshake"]) ? (string) $peer["last-handshake"] : null,
            endpoint: self::endpoint($peer),
            rx: self::int($peer["rx"] ?? 0),
            tx: self::int($peer["tx"] ?? 0),
            safe: [
                "id" => (string) ($peer[".id"] ?? ""),
                "interface" => (string) ($peer["interface"] ?? ""),
                "public_key" => (string) ($peer["public-key"] ?? ""),
                "allowed_address" => $allowed,
                "disabled" => self::bool($peer["disabled"] ?? false),
                "comment" => (string) ($peer["comment"] ?? ""),
                "last_handshake" => (string) ($peer["last-handshake"] ?? ""),
                "current_endpoint" => self::endpoint($peer),
                "rx" => self::int($peer["rx"] ?? 0),
                "tx" => self::int($peer["tx"] ?? 0),
            ],
        );
    }

    public function primaryIp(): ?string
    {
        return $this->allowedIps[0] ?? null;
    }

    public function isActive(): bool
    {
        return ! $this->disabled;
    }

    public function identity(): string
    {
        if ($this->publicKey) {
            return "key:" . $this->publicKey;
        }

        return "ip:" . ($this->primaryIp() ?? $this->id);
    }

    public function lastHandshakeAt(?CarbonInterface $scanTime = null): ?Carbon
    {
        $seconds = $this->lastHandshakeSeconds();
        if ($seconds === null) {
            return null;
        }

        return Carbon::instance($scanTime ?? now())->subSeconds($seconds);
    }

    public function lastHandshakeSeconds(): ?int
    {
        $raw = trim((string) $this->lastHandshakeRaw);
        if ($raw === "" || strtolower($raw) === "never") {
            return null;
        }

        if (ctype_digit($raw)) {
            return (int) $raw;
        }

        $seconds = 0;
        $matched = preg_match_all("/(\d+)\s*([wdhms])/i", $raw, $parts, PREG_SET_ORDER);
        if (! $matched) {
            return null;
        }

        foreach ($parts as $part) {
            $value = (int) $part[1];
            $seconds += match (strtolower($part[2])) {
                "w" => $value * 604800,
                "d" => $value * 86400,
                "h" => $value * 3600,
                "m" => $value * 60,
                default => $value,
            };
        }

        return $seconds;
    }

    private static function endpoint(array $peer): ?string
    {
        $address = trim((string) ($peer["current-endpoint-address"] ?? ""));
        if ($address === "") {
            return null;
        }
        $port = trim((string) ($peer["current-endpoint-port"] ?? ""));

        return $port !== "" ? $address . ":" . $port : $address;
    }

    private static function bool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower((string) $value), ["1", "true", "yes", "on"], true);
    }

    private static function int(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        return (int) preg_replace("/[^0-9-]/", "", (string) $value);
    }
}

