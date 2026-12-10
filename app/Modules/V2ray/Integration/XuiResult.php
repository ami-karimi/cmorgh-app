<?php

namespace App\Modules\V2ray\Integration;

/**
 * Uniform result of every 3x-ui call so callers never touch HTTP details.
 * Mirrors the ['status' => bool, 'message' => string] convention used by the
 * existing WireGuard/RADIUS services while adding typed data and metadata.
 */
final class XuiResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly string $message = '',
        public readonly mixed $data = null,
        public readonly ?int $http = null,
        public readonly ?int $durationMs = null,
        public readonly ?string $errorCode = null,
    ) {
    }

    public static function ok(mixed $data = null, string $message = ''): self
    {
        return new self(true, $message, $data);
    }

    public static function fail(string $message, ?int $http = null, mixed $data = null, ?string $code = null): self
    {
        return new self(false, $message, $data, $http, null, $code);
    }

    public function withDuration(?int $durationMs): self
    {
        return new self($this->ok, $this->message, $this->data, $this->http, $durationMs, $this->errorCode);
    }

    public function data(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->data;
        }

        return is_array($this->data) ? ($this->data[$key] ?? $default) : $default;
    }

    public function toArray(): array
    {
        return [
            'ok' => $this->ok,
            'message' => $this->message,
            'data' => $this->data,
            'http' => $this->http,
            'duration_ms' => $this->durationMs,
            'error_code' => $this->errorCode,
        ];
    }
}
