<?php

namespace App\Contracts;

/**
 * Supplies the live interface details of a WireGuard server (RouterOS).
 *
 * An interface exists so the mobile endpoint can be tested without a real MikroTik.
 */
interface WireGuardInfoProvider
{
    /**
     * @return array{public_key: string, listen_port: int}
     *
     * @throws \RuntimeException when the server cannot be reached or the interface is missing
     */
    public function interfaceInfoFor(int $serverId): array;
}
