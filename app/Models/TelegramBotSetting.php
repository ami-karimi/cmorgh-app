<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class TelegramBotSetting extends Model
{
    protected $table = 'telegram_bot_settings';

    protected $fillable = [
        'bot_token', 'bot_username', 'bot_name', 'enabled',
        'last_tested_at', 'last_test_ok', 'last_test_error',
        'last_success_at', 'last_error', 'last_error_at',
    ];

    protected $hidden = ['bot_token'];

    protected $casts = [
        'enabled' => 'boolean',
        'last_tested_at' => 'datetime',
        'last_test_ok' => 'boolean',
        'last_success_at' => 'datetime',
        'last_error_at' => 'datetime',
    ];

    /** A single settings row backs the whole installation. */
    public static function current(): self
    {
        return self::query()->firstOrCreate([], ['enabled' => true]);
    }

    /**
     * Decrypt failures (for example after an APP_KEY rotation) must not take
     * down the admin panel; they simply look like a missing token.
     */
    protected function botToken(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?string {
                if (! $value) {
                    return null;
                }

                try {
                    return Crypt::decryptString($value);
                } catch (\Throwable) {
                    return null;
                }
            },
            set: fn (?string $value): ?string => $value ? Crypt::encryptString($value) : null,
        );
    }

    public function hasStoredToken(): bool
    {
        return filled($this->bot_token);
    }
}
