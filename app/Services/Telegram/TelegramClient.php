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

    /**
     * Upload a document as multipart/form-data.
     *
     * The file is attached as an open stream, so a large backup is never
     * loaded into PHP memory. The standard Bot API accepts documents up to
     * 50 MB; local Bot API servers accept much larger files.
     *
     * @return array<string, mixed>
     */
    public function sendDocument(
        string $chatId,
        string $filePath,
        string $filename,
        string $caption = '',
        string $parseMode = '',
        ?int $timeout = null,
    ): array {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new TelegramApiException('فایل ارسال‌شده پیدا نشد یا قابل خواندن نیست.');
        }

        $handle = @fopen($filePath, 'rb');

        if ($handle === false) {
            throw new TelegramApiException('باز کردن فایل بکاپ برای ارسال ناموفق بود.');
        }

        $payload = [
            'chat_id' => $chatId,
            'disable_content_type_detection' => true,
        ];

        if ($caption !== '') {
            $payload['caption'] = $caption;

            if ($parseMode !== '') {
                $payload['parse_mode'] = $parseMode;
            }
        }

        try {
            $response = Http::timeout(max(1, $timeout ?: $this->timeout))
                ->connectTimeout(max(1, $this->connectTimeout))
                ->acceptJson()
                ->attach('document', $handle, $filename)
                ->post($this->url('sendDocument'), $payload);
        } catch (ConnectionException $e) {
            throw new TelegramApiException(
                'اتصال به Telegram برقرار نشد: '.$this->scrub($e->getMessage())
            );
        } catch (\Throwable $e) {
            throw new TelegramApiException(
                'خطای شبکه هنگام ارتباط با Telegram: '.$this->scrub($e->getMessage())
            );
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        return $this->interpret($response);
    }

    /** @return array<string, mixed> */
    private function call(string $method, array $payload = []): array
    {
        $url = $this->url($method);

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

        return $this->interpret($response);
    }

    /**
     * @param  \Illuminate\Http\Client\Response  $response
     * @return array<string, mixed>
     */
    private function interpret($response): array
    {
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

    private function url(string $method): string
    {
        return rtrim((string) ($this->apiUrl ?: 'https://api.telegram.org'), '/')
            .'/bot'.$this->token.'/'.$method;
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
