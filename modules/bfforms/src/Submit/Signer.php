<?php

declare(strict_types=1);

namespace Bfforms\Submit;

/**
 * Signs what the page carries so the submit route can trust it without a registry table
 * (decision for spec §8.2 / §15.2):
 *
 * - the binding (provider + form id + element key): a visitor cannot point an element at
 *   another form or provider;
 * - the render time, for the minimum fill time check.
 *
 * Only ids are signed, never plugin config. HMAC-SHA256 with the site secret.
 */
final class Signer
{
    public function __construct(private readonly string $secret)
    {
        if (strlen($secret) < 16) {
            throw new \InvalidArgumentException('The signing secret must be at least 16 bytes.');
        }
    }

    public function signBinding(Binding $binding): string
    {
        return $this->sign('b', json_encode([$binding->provider, $binding->formId, $binding->key], JSON_THROW_ON_ERROR));
    }

    public function verifyBinding(string $token): ?Binding
    {
        $payload = $this->verify('b', $token);
        if ($payload === null) {
            return null;
        }
        $data = json_decode($payload, true);
        if (!is_array($data) || count($data) !== 3 || !array_is_list($data)) {
            return null;
        }
        [$provider, $formId, $key] = $data;
        if (!is_string($provider) || !is_string($formId) || !is_string($key) || $provider === '' || $formId === '') {
            return null;
        }

        return new Binding($provider, $formId, $key);
    }

    public function signTime(int $timestamp): string
    {
        return $this->sign('t', (string) $timestamp);
    }

    public function verifyTime(string $token): ?int
    {
        $payload = $this->verify('t', $token);

        return $payload !== null && ctype_digit($payload) ? (int) $payload : null;
    }

    private function sign(string $purpose, string $payload): string
    {
        $encoded = self::b64($payload);

        return $encoded . '.' . self::b64(hash_hmac('sha256', "{$purpose}|{$encoded}", $this->secret, true));
    }

    private function verify(string $purpose, string $token): ?string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || strlen($token) > 1024) {
            return null;
        }
        [$encoded, $mac] = $parts;
        $expected = self::b64(hash_hmac('sha256', "{$purpose}|{$encoded}", $this->secret, true));
        if (!hash_equals($expected, $mac)) {
            return null;
        }
        $payload = base64_decode(strtr($encoded, '-_', '+/'), true);

        return $payload === false ? null : $payload;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
