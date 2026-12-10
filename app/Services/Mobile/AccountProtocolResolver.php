<?php

namespace App\Services\Mobile;

use App\Models\Accounts;

/**
 * Single source of truth for "what is this account" on the mobile side.
 *
 * The account type is derived from the account/group service group and the presence of a
 * WireGuard peer. The mobile app must never decide this on its own; it only renders what the
 * backend reports.
 */
class AccountProtocolResolver
{
    public const TYPE_L2TP_CISCO = 'L2TP_CISCO';
    public const TYPE_WIREGUARD = 'WIREGUARD';
    public const TYPE_V2RAY = 'V2RAY';
    public const TYPE_OTHER = 'OTHER';

    public function typeFor(Accounts $account): string
    {
        $haystack = strtolower(implode(' ', array_filter([
            (string) $account->service_group,
            (string) ($account->group?->service_group ?? ''),
        ])));

        // The explicit service group always wins; a WireGuard peer alone must not turn an L2TP
        // account into a WireGuard account (for example after a migration).
        if (str_contains($haystack, 'wireguard')) {
            return self::TYPE_WIREGUARD;
        }

        if (str_contains($haystack, 'l2tp') || str_contains($haystack, 'sstp')) {
            return self::TYPE_L2TP_CISCO;
        }

        if (str_contains($haystack, 'v2ray') || str_contains($haystack, 'xray')) {
            return self::TYPE_V2RAY;
        }

        // Only when the account carries no protocol at all, fall back to the peer it owns.
        if ($account->wireguardUser()->exists()) {
            return self::TYPE_WIREGUARD;
        }

        return self::TYPE_OTHER;
    }

    /** @return list<string> protocols the account is allowed to use */
    public function supportedProtocols(Accounts $account): array
    {
        return match ($this->typeFor($account)) {
            self::TYPE_WIREGUARD => ['WIREGUARD'],
            self::TYPE_L2TP_CISCO => ['SSTP', 'L2TP'],
            self::TYPE_V2RAY => [strtoupper((string) ($account->v2rayClient?->protocol ?: 'VLESS'))],
            default => ['SSTP'],
        };
    }
}
