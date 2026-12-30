<?php

declare(strict_types=1);

use Bfforms\Submit\Binding;
use Bfforms\Submit\Signer;

const SECRET = 'test-secret-test-secret-test-secret';

it('round-trips a binding and a timestamp', function () {
    $signer = new Signer(SECRET);
    $binding = $signer->verifyBinding($signer->signBinding(new Binding('cf7', '556', 'abc123')));

    expect([$binding?->provider, $binding?->formId, $binding?->key])->toBe(['cf7', '556', 'abc123'])
        ->and($signer->verifyTime($signer->signTime(1_700_000_000, $binding), $binding))->toBe(1_700_000_000);
});

it('binds a time stamp to its form', function () {
    $signer = new Signer(SECRET);
    $stamp = $signer->signTime(1_700_000_000, new Binding('cf7', '556', 'k'));

    expect($signer->verifyTime($stamp, new Binding('cf7', '557', 'k')))->toBeNull()
        ->and($signer->verifyTime($stamp, new Binding('cf7', '556', 'other')))->toBeNull()
        ->and($signer->verifyTime($stamp, new Binding('gf', '556', 'k')))->toBeNull()
        ->and($signer->verifyTime($stamp, new Binding('cf7', '556', 'k')))->toBe(1_700_000_000);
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
        ->and($signer->verifyBinding($signer->signTime(5, new Binding('cf7', '556', 'k'))))->toBeNull() // time token as binding
        ->and($signer->verifyTime($token, new Binding('cf7', '556', 'k')))->toBeNull();               // binding as time token
});

it('refuses an oversized token without taking it apart', function () {
    $signer = new Signer(SECRET);
    $token = str_repeat('.', 7_000_000);
    memory_reset_peak_usage();
    $before = memory_get_usage();

    expect($signer->verifyBinding($token))->toBeNull()
        ->and($signer->verifyTime($token, new Binding('cf7', '556', 'k')))->toBeNull()
        ->and(memory_get_peak_usage() - $before)->toBeLessThan(1_000_000);
});

it('refuses a short secret', function () {
    new Signer('short');
})->throws(InvalidArgumentException::class);

it('names a value so that nobody without the secret can guess it', function () {
    $name = (new Signer(SECRET))->digest('203.0.113.9');

    expect($name)->toBe((new Signer(SECRET))->digest('203.0.113.9'))
        ->not->toBe(hash('sha256', '203.0.113.9'))
        ->not->toBe((new Signer('another-secret-0123456789'))->digest('203.0.113.9'));
});
