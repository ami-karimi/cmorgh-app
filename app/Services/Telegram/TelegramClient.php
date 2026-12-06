<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Thin, testable wrapper around the Telegram Bot HTTP API.
 *
 * Only this class talks to Telegram over HTTP. It never logs the bot token
 * and scrubs the token from every exception message because the token is
 * part of the request URL.
 */
class TelegramClient
{
    public function __construct(
        private readonly string $token,
        private readonly ?string $apiUrl = null,
        private readonly int $timeout = 10,
        private readonly int $connectTimeout = 5,
    ) {}

    public function getMe(): array
    {
        return $this->call('getMe');
    }

    public function sendMessage(string $chatId, string $text, string $parseMode = '', bool $disablePreview = true): array
    {
        $payload = [
            'chat_id' => $chatId,
            'text' => $text,
            'disable_web_page_preview' => $disablePreview,
        ];

        if ($parseMode !== '') {
            $payload['parse_mode'] = $parseMode;
        }

        return $this->call('sendMessage', $payload);
    }

    /** @return array<string, mixed> */
    private function call(string $method, array $payload = []): array
    {
        $url = rtrim((string) ($this->apiUrl ?: 'https://api.telegram.org'), '/')
            .'/bot'.$this->token.'/'.$method;

        try {
            $request = $this->request();

            $response = $payload === []
                ? $request->get($url)
                : $request->asJson()->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new TelegramApiException(
                'اتصال به Telegram برقرار نشد: '.$this->scrub($e->getMessage())
            );
        } catch (\Throwable $e) {
            throw new TelegramApiException(
                'خطای شبکه هنگام ارتباط با Telegram: '.$this->scrub($e->getMessage())
            );
        }

        $json = $response->json();
        $json = is_array($json) ? $json : [];

        if (! $response->successful() || ($json['ok'] ?? false) !== true) {
            $description = (string) ($json['description'] ?? 'پاسخ نامعتبر از Telegram');
            $errorCode = isset($json['error_code']) ? (int) $json['error_code'] : $response->status();
            $retryAfter = isset($json['parameters']['retry_after'])
                ? (int) $json['parameters']['retry_after']
                : null;

            throw new TelegramApiException(
                $this->scrub('Telegram API: '.$description.' (code '.$errorCode.')'),
                $errorCode,
                $retryAfter,
            );
        }

        return $json;
    }

    private function request(): PendingRequest
    {
        return Http::timeout(max(1, $this->timeout))
            ->connectTimeout(max(1, $this->connectTimeout))
            ->acceptJson();
    }

    private function scrub(string $message): string
    {
        if ($this->token === '') {
            return $message;
        }

        return str_replace($this->token, '***', $message);
    }
}
