<?php

declare(strict_types=1);

use Bfforms\Forward\ClientAddress;
use Bfforms\Forward\ForwardTrust;
use Bfforms\Forward\NoForwardTrust;
use Bfforms\WordPress\ConnectorForwardTrust;

// The WordPress option store, for ConnectorForwardTrust only.
if (!function_exists('get_option')) {
    function get_option(string $option, mixed $default = false): mixed
    {
        return $GLOBALS['bfforms_test_options'][$option] ?? $default;
    }
}

const FWD_SECRET = 'sfwd_test-forward-secret';

function acceptOnly(string $secret): ForwardTrust
{
    return new class ($secret) implements ForwardTrust {
        public function __construct(private string $secret) {}

        public function verify(#[\SensitiveParameter] string $candidate): bool
        {
            return $candidate === $this->secret;
        }
    };
}

it('ignores X-Forwarded-For without a forward secret', function () {
    expect(ClientAddress::resolve('203.0.113.9', '', '198.51.100.7', acceptOnly(FWD_SECRET)))
        ->toBe(['ip' => '203.0.113.9', 'forwarded' => false]);
});

it('refuses a wrong forward secret instead of falling back', function () {
    expect(ClientAddress::resolve('203.0.113.9', 'guess', '198.51.100.7', acceptOnly(FWD_SECRET)))->toBeNull()
        ->and(ClientAddress::resolve('203.0.113.9', FWD_SECRET, '198.51.100.7', new NoForwardTrust()))->toBeNull();
});

it('takes the visitor address from the first X-Forwarded-For entry behind a valid secret', function () {
    $trust = acceptOnly(FWD_SECRET);

    expect(ClientAddress::resolve('10.0.0.1', FWD_SECRET, '198.51.100.7, 10.0.0.2', $trust))
        ->toBe(['ip' => '198.51.100.7', 'forwarded' => true])
        ->and(ClientAddress::resolve('10.0.0.1', FWD_SECRET, '2001:db8::1', $trust)['ip'] ?? null)->toBe('2001:db8::1')
        // Not an address: keep the peer rather than bucket everyone under a forged string.
        ->and(ClientAddress::resolve('10.0.0.1', FWD_SECRET, 'evil<script>', $trust)['ip'] ?? null)->toBe('10.0.0.1')
        ->and(ClientAddress::resolve('10.0.0.1', FWD_SECRET, '', $trust)['ip'] ?? null)->toBe('10.0.0.1');
});

it('verifies against the hash the static-export connector stores', function () {
    $trust = new ConnectorForwardTrust();

    $GLOBALS['bfforms_test_options'] = [];
    expect($trust->verify(FWD_SECRET))->toBeFalse();

    $GLOBALS['bfforms_test_options'] = [ConnectorForwardTrust::OPTION => ['hash' => 'sha256:' . hash('sha256', FWD_SECRET), 'created_at' => '2026-12-11T00:00:00Z']];
    expect($trust->verify(FWD_SECRET))->toBeTrue()
        ->and($trust->verify(FWD_SECRET . 'x'))->toBeFalse()
        ->and($trust->verify(''))->toBeFalse();

    $GLOBALS['bfforms_test_options'] = [ConnectorForwardTrust::OPTION => 'sha256:' . hash('sha256', FWD_SECRET)];
    expect($trust->verify(FWD_SECRET))->toBeFalse();
});
