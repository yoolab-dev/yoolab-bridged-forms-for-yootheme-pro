<?php

declare(strict_types=1);

use Bfforms\Submit\Binding;
use Bfforms\Submit\Signer;

const SECRET = 'test-secret-test-secret-test-secret';

it('round-trips a binding and a timestamp', function () {
    $signer = new Signer(SECRET);
    $binding = $signer->verifyBinding($signer->signBinding(new Binding('cf7', '556', 'abc123')));

    expect([$binding?->provider, $binding?->formId, $binding?->key])->toBe(['cf7', '556', 'abc123'])
        ->and($signer->verifyTime($signer->signTime(1_700_000_000)))->toBe(1_700_000_000);
});

it('rejects tampered, foreign, malformed and cross-purpose tokens', function () {
    $signer = new Signer(SECRET);
    $token = $signer->signBinding(new Binding('cf7', '556', 'k'));
    [$payload, $mac] = explode('.', $token);
    $forged = rtrim(strtr(base64_encode('["cf7","1","k"]'), '+/', '-_'), '=') . '.' . $mac;

    expect($signer->verifyBinding($forged))->toBeNull()                                  // other form id, same MAC
        ->and((new Signer('another-secret-0123456789'))->verifyBinding($token))->toBeNull()
        ->and($signer->verifyBinding('garbage'))->toBeNull()
        ->and($signer->verifyBinding(''))->toBeNull()
        ->and($signer->verifyBinding($signer->signTime(5)))->toBeNull()                  // time token as binding
        ->and($signer->verifyTime($token))->toBeNull();                                  // binding as time token
});

it('refuses a short secret', function () {
    new Signer('short');
})->throws(InvalidArgumentException::class);
