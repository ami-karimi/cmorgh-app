<?php

namespace App\Services\Telegram;

use RuntimeException;

class TelegramApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $errorCode = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public function isRateLimited(): bool
    {
        return $this->errorCode === 429;
    }

    /**
     * Errors that will not go away by retrying: bad token, wrong chat id,
     * invalid request or a document larger than the API accepts. Retrying
     * those only creates noise and duplicate load.
     */
    public function isPermanent(): bool
    {
        return in_array($this->errorCode, [400, 401, 403, 404, 413], true);
    }

    public function isTooLarge(): bool
    {
        if ($this->errorCode === 413) {
            return true;
        }

        $message = mb_strtolower($this->getMessage());

        return str_contains($message, 'too big')
            || str_contains($message, 'too large')
            || str_contains($message, 'file is too big');
    }
}
