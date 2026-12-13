<?php

declare(strict_types=1);

namespace Bfforms\Forward;

/**
 * Who submitted: the socket peer, or — only behind a verified forward secret — the visitor
 * address the Worker puts in X-Forwarded-For (its first entry, which the Worker sets from
 * CF-Connecting-IP). Without the secret the header is believed only when the socket peer is one
 * of the site's trusted proxies (TrustedProxies), so it cannot be spoofed.
 */
final class ClientAddress
{
    /**
     * @return array{ip: string, forwarded: bool}|null null when a forward secret was sent and is wrong
     */
    public static function resolve(string $remoteAddr, string $secret, string $forwardedFor, ForwardTrust $trust, ?TrustedProxies $proxies = null): ?array
    {
        if ($secret === '') {
            return ['ip' => $proxies !== null ? $proxies->client($remoteAddr, $forwardedFor) : $remoteAddr, 'forwarded' => false];
        }
        if (!$trust->verify($secret)) {
            return null;
        }
        $first = trim(explode(',', $forwardedFor, 2)[0]);
        $ip = filter_var($first, FILTER_VALIDATE_IP) !== false ? $first : $remoteAddr;

        return ['ip' => $ip, 'forwarded' => true];
    }
}
