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

/** A token as the signer makes it, for any payload: what only somebody who has the secret can send. */
function signedAs(string $purpose, string $payload, ?string $encoded = null): string
{
    $b64 = static fn(string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    $encoded ??= $b64($payload);

    return $encoded . '.' . $b64(hash_hmac('sha256', "{$purpose}|{$encoded}", SECRET, true));
}

it('takes a secret of 16 bytes and refuses one of 15', function () {
    expect(new Signer(str_repeat('s', 16)))->toBeInstanceOf(Signer::class)
        ->and(fn() => new Signer(str_repeat('s', 15)))->toThrow(InvalidArgumentException::class);
});

it('reads a binding only from three texts that name a provider and a form, even when the signature is right', function (string $payload) {
    expect((new Signer(SECRET))->verifyBinding(signedAs('b', $payload)))->toBeNull();
})->with([
    'not JSON' => ['cf7'],
    'one text' => ['"cf7"'],
    'two values' => ['["cf7","556"]'],
    'four values' => ['["cf7","556","k","x"]'],
    'named values' => ['{"provider":"cf7","form":"556","key":"k"}'],
    'a provider that is a number' => ['[7,"556","k"]'],
    'a form that is a number' => ['["cf7",556,"k"]'],
    'a key that is a number' => ['["cf7","556",3]'],
    'a key that is nothing' => ['["cf7","556",null]'],
    'no provider' => ['["","556","k"]'],
    'no form' => ['["cf7","","k"]'],
]);

it('reads a binding with an empty key', function () {
    $binding = (new Signer(SECRET))->verifyBinding(signedAs('b', '["cf7","556",""]'));

    expect([$binding?->provider, $binding?->formId, $binding?->key])->toBe(['cf7', '556', '']);
});

it('reads a time only as a whole number that is not negative, even when the signature is right', function (string $payload) {
    expect((new Signer(SECRET))->verifyTime(signedAs('t', $payload), new Binding('cf7', '556', 'k')))->toBeNull();
})->with([
    'a number alone' => ['5'],
    'a negative time' => ['[-1,"cf7","556","k"]'],
    'a time as a text' => ['["5","cf7","556","k"]'],
    'a time with a fraction' => ['[5.5,"cf7","556","k"]'],
    'no time' => ['[null,"cf7","556","k"]'],
    'a fifth value' => ['[5,"cf7","556","k","x"]'],
    'named values' => ['{"t":5,"p":"cf7","f":"556","k":"k"}'],
]);

it('reads the time zero', function () {
    expect((new Signer(SECRET))->verifyTime(signedAs('t', '[0,"cf7","556","k"]'), new Binding('cf7', '556', 'k')))->toBe(0);
});

it('reads a token of 1024 characters, the longest, and none that is longer', function () {
    $signer = new Signer(SECRET);
    $longest = $signer->signBinding(new Binding('cf7', '556', str_repeat('k', 719)));
    $longer = $signer->signBinding(new Binding('cf7', '556', str_repeat('k', 720)));

    expect(strlen($longest))->toBe(1024)
        ->and($signer->verifyBinding($longest)?->key)->toBe(str_repeat('k', 719))
        ->and(strlen($longer))->toBeGreaterThan(1024)
        ->and($signer->verifyBinding($longer))->toBeNull();
});

it('refuses a signed token whose first part is not clean base64', function () {
    $encoded = rtrim(strtr(base64_encode('["cf7","556","k"]'), '+/', '-_'), '=');

    expect((new Signer(SECRET))->verifyBinding(signedAs('b', '', $encoded))?->formId)->toBe('556')
        ->and((new Signer(SECRET))->verifyBinding(signedAs('b', '', $encoded . '!')))->toBeNull();
});

it('makes tokens of letters, digits, "-" and "_", which a form field and an address carry unchanged', function (string $key) {
    $signer = new Signer(SECRET);
    $binding = new Binding('cf7', '556', $key);

    expect($signer->signBinding($binding))->toMatch('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/')
        ->and($signer->signTime(1_700_000_000, $binding))->toMatch('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/');
})->with(['k', 'kk', 'kkk', 'key?>~']);
