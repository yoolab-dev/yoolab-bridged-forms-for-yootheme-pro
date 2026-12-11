<?php

declare(strict_types=1);

use Bfforms\Joomla\ConnectorForwardTrust;

$secret = 'sfwd_' . str_repeat('ab', 32);
$hash = 'sha256:' . hash('sha256', $secret);

it('accepts the secret whose hash the connector stored', function () use ($secret, $hash) {
    expect((new ConnectorForwardTrust(fn() => $hash))->verify($secret))->toBeTrue();
});

it('refuses a wrong or empty secret', function () use ($secret, $hash) {
    $trust = new ConnectorForwardTrust(fn() => $hash);

    expect($trust->verify($secret . 'x'))->toBeFalse()
        ->and($trust->verify(''))->toBeFalse();
});

it('trusts nothing without a connector hash, or with one in another format', function () use ($secret) {
    expect((new ConnectorForwardTrust(fn() => ''))->verify($secret))->toBeFalse()
        // A plaintext secret in the row is never compared.
        ->and((new ConnectorForwardTrust(fn() => $secret))->verify($secret))->toBeFalse()
        ->and((new ConnectorForwardTrust(fn() => 'sha256:' . strtoupper(hash('sha256', $secret))))->verify($secret))->toBeFalse();
});
