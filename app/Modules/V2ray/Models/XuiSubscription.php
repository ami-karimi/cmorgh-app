<?php

namespace App\Modules\V2ray\Models;

use App\Models\Accounts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class XuiSubscription extends Model
{
    protected $table = 'xui_subscriptions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'revoked_at' => 'datetime',
            'last_access_at' => 'datetime',
        ];
    }

    public function account()
    {
        return $this->belongsTo(Accounts::class, 'account_id');
    }

    /** Issue (or re-enable) the single subscription link of an account. */
    public static function issue(Accounts $account, ?int $actorId = null): self
    {
        $subscription = static::firstOrNew(['account_id' => $account->id]);
        if (! $subscription->exists || ! $subscription->token) {
            $subscription->token = Str::random(48);
        }
        $subscription->enabled = true;
        $subscription->revoked_at = null;
        $subscription->created_by = $subscription->created_by ?: $actorId;

        $subscription->save();

        return $subscription;
    }

    public function revoke(): void
    {
        $this->forceFill(['enabled' => false, 'revoked_at' => now()])->save();
    }

    public function rotate(): string
    {
        $this->forceFill([
            'token' => Str::random(48),
            'enabled' => true,
            'revoked_at' => null,
            'access_count' => 0,
        ])->save();

        return $this->token;
    }

    public function url(): string
    {
        return $this->publicUrl('/v2ray/sub/' . $this->token);
    }

    public function statusUrl(): string
    {
        return $this->publicUrl('/v2ray/status/' . $this->token);
    }

    /**
     * Absolute HTTPS URL of a public subscription page.
     *
     * The mobile client refuses plain HTTP (it would expose the subscription token), but TLS is
     * usually terminated by a reverse proxy, so the request scheme alone is not trustworthy. A
     * deployment can pin the public base URL through XUI_PUBLIC_BASE_URL; otherwise production
     * forces https while local/testing keep the request scheme.
     */
    private function publicUrl(string $path): string
    {
        $base = rtrim((string) config('v2ray.public_base_url', ''), '/');
        if ($base !== '') {
            return $base . $path;
        }

        return app()->environment(['local', 'testing']) ? url($path) : secure_url($path);
    }
}