<?php

namespace App\Services;

use App\Models\TelegramPanelLoginToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TelegramPanelLoginService
{
    public const TTL_MINUTES = 5;

    public function createLink(User $user): string
    {
        $plainToken = Str::random(64);
        $hashed = hash('sha256', $plainToken);

        TelegramPanelLoginToken::create([
            'user_id' => $user->id,
            'token_hash' => $hashed,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 500, ''),
        ]);

        // Opportunistic cleanup: old, expired, or already consumed rows.
        TelegramPanelLoginToken::where(function ($query) {
            $query->where('expires_at', '<', now()->subDay())
                ->orWhere('used_at', '<', now()->subDay());
        })->delete();

        $path = route('telegram.panel.login', ['token' => $plainToken], false);
        $base = rtrim((string) (config('telegram.panel_url') ?: config('app.url')), '/');

        return $base.$path;
    }

    public function consume(string $plainToken): ?User
    {
        if (strlen($plainToken) < 32 || strlen($plainToken) > 128) {
            return null;
        }

        $hashed = hash('sha256', $plainToken);

        return DB::transaction(function () use ($hashed) {
            $token = TelegramPanelLoginToken::where('token_hash', $hashed)
                ->lockForUpdate()
                ->first();

            if (! $token || $token->used_at !== null || $token->expires_at->isPast()) {
                return null;
            }

            $user = User::whereKey($token->user_id)
                ->where('is_active', 1)
                ->first();

            if (! $user || $user->isArchiveCustomer()) {
                $token->delete();

                return null;
            }

            $token->forceFill(['used_at' => now()])->save();

            return $user;
        });
    }
}
