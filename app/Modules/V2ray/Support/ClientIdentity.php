<?php

namespace App\Modules\V2ray\Support;

use App\Models\Accounts;
use Illuminate\Support\Str;

/**
 * Deterministic identities for a 3x-ui client.
 *
 * The email is derived from the Arta account id, which makes provisioning
 * idempotent: a retried request always targets the same remote identity and
 * 3x-ui reuses the stored credentials instead of creating a duplicate.
 */
final class ClientIdentity
{
    public static function email(Accounts $account): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $account->username) ?: 'user';

        return 'arta-' . $account->id . '-' . mb_substr($safe, 0, 40);
    }

    public static function uuid(Accounts $account): string
    {
        $existing = trim((string) ($account->uuid_v2ray ?? ''));

        return $existing !== '' ? $existing : (string) Str::uuid();
    }

    public static function subId(): string
    {
        return str_replace('-', '', (string) Str::uuid());
    }

    public static function password(): string
    {
        return Str::random(16);
    }
}
