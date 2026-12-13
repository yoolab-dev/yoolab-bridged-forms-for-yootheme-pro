<?php

declare(strict_types=1);

namespace Bfforms\Forward;

/**
 * Reverse proxies in front of the site whose X-Forwarded-For can be believed (review S3).
 * Without them, every visitor behind a proxy that does not restore the real address shares the
 * proxy's address, so one rate-limit bucket would block the form for everyone.
 *
 * Configured with BFFORMS_TRUSTED_PROXIES (constant or environment variable): comma-separated
 * addresses or CIDR ranges, IPv4 or IPv6, e.g. "10.0.0.0/8, 2001:db8::/32".
 */
final class TrustedProxies
{
    /** @param list<array{string, int}> $ranges packed network address, prefix length */
    private function __construct(private readonly array $ranges) {}

    public static function fromEnvironment(): self
    {
        $value = defined('BFFORMS_TRUSTED_PROXIES') ? constant('BFFORMS_TRUSTED_PROXIES') : getenv('BFFORMS_TRUSTED_PROXIES');

        return self::parse(is_string($value) ? $value : '');
    }

    /** Invalid entries are skipped (never trusted). */
    public static function parse(string $list): self
    {
        $ranges = [];
        foreach (explode(',', $list) as $entry) {
            [$address, $prefix] = array_pad(explode('/', trim($entry), 2), 2, null);
            $packed = $address !== null && filter_var($address, FILTER_VALIDATE_IP) !== false ? inet_pton($address) : false;
            if ($packed === false) {
                continue;
            }
            $bits = strlen($packed) * 8;
            $length = $prefix === null ? $bits : (ctype_digit($prefix) ? (int) $prefix : -1);
            if ($length < 0 || $length > $bits) {
                continue;
            }
            $ranges[] = [$packed, $length];
        }

        return new self($ranges);
    }

    /**
     * Binary form of an address, with an IPv4-mapped IPv6 address (`::ffff:a.b.c.d`, what a
     * dual-stack socket reports for IPv4 visitors) turned back into its 4-byte IPv4 form.
     */
    public static function pack(string $ip): string|false
    {
        $packed = filter_var($ip, FILTER_VALIDATE_IP) !== false ? inet_pton($ip) : false;
        if (is_string($packed) && strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return substr($packed, 12);
        }

        return $packed;
    }

    public function contains(string $ip): bool
    {
        $packed = self::pack($ip);
        if ($packed === false) {
            return false;
        }
        foreach ($this->ranges as [$network, $length]) {
            if (strlen($network) !== strlen($packed)) {
                continue;
            }
            $bytes = intdiv($length, 8);
            $rest = $length % 8;
            if (substr($packed, 0, $bytes) !== substr($network, 0, $bytes)) {
                continue;
            }
            if ($rest === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $rest)) & 0xFF;
            if ((ord($packed[$bytes]) & $mask) === (ord($network[$bytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The client behind trusted proxies: X-Forwarded-For read from the right, skipping trusted
     * hops (each proxy appends the address it received from, so the left part can be forged).
     */
    public function client(string $remoteAddr, string $forwardedFor): string
    {
        if (!$this->contains($remoteAddr)) {
            return $remoteAddr;
        }
        $client = $remoteAddr;
        foreach (array_reverse(array_map('trim', explode(',', $forwardedFor))) as $hop) {
            if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
                break;
            }
            $client = $hop;
            if (!$this->contains($hop)) {
                break;
            }
        }

        return $client;
    }
}
