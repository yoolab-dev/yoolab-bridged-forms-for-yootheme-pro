<?php

declare(strict_types=1);

use Bfforms\Forward\TrustedProxies;

/** Which addresses count as the site's own proxies. A mistake here lets a visitor choose the address the rate limit counts. */
it('trusts a single address and nothing beside it', function () {
    $proxies = TrustedProxies::parse('192.0.2.1/32, 2001:db8::7/128');

    expect($proxies->contains('192.0.2.1'))->toBeTrue()
        ->and($proxies->contains('192.0.2.2'))->toBeFalse()
        ->and($proxies->contains('192.0.2.0'))->toBeFalse()
        ->and($proxies->contains('2001:db8::7'))->toBeTrue()
        ->and($proxies->contains('2001:db8::6'))->toBeFalse()
        ->and(TrustedProxies::parse('192.0.2.1')->contains('192.0.2.1'))->toBeTrue()
        ->and(TrustedProxies::parse('192.0.2.1')->contains('192.0.2.3'))->toBeFalse();
});

it('reads a range that ends inside a byte', function () {
    // 10 and 11 share their first seven bits; 12 does not.
    expect(TrustedProxies::parse('10.0.0.0/7')->contains('11.255.0.1'))->toBeTrue()
        ->and(TrustedProxies::parse('10.0.0.0/7')->contains('12.0.0.1'))->toBeFalse()
        ->and(TrustedProxies::parse('10.0.0.0/7')->contains('8.0.0.1'))->toBeFalse()
        ->and(TrustedProxies::parse('2001:db8:ab00::/41')->contains('2001:db8:ab7f::1'))->toBeTrue()
        ->and(TrustedProxies::parse('2001:db8:ab00::/41')->contains('2001:db8:ab80::1'))->toBeFalse();
});

it('trusts a whole family only when asked to, and never the other family with it', function () {
    expect(TrustedProxies::parse('0.0.0.0/0')->contains('203.0.113.9'))->toBeTrue()
        ->and(TrustedProxies::parse('0.0.0.0/0')->contains('2001:db8::1'))->toBeFalse()
        ->and(TrustedProxies::parse('::/0')->contains('2001:db8::1'))->toBeTrue()
        ->and(TrustedProxies::parse('::/0')->contains('203.0.113.9'))->toBeFalse();
});

it('skips an entry it cannot read, trusts nobody for it, and still reads the next one', function (string $entry) {
    $proxies = TrustedProxies::parse("{$entry}, 198.18.0.0/15");

    expect($proxies->contains('10.1.1.1'))->toBeFalse()
        ->and($proxies->contains('203.0.113.9'))->toBeFalse()
        ->and($proxies->contains('198.19.4.4'))->toBeTrue();
})->with([
    'a word' => ['bogus'],
    'no address' => [''],
    'a prefix that is no number' => ['10.0.0.0/abc'],
    'a negative prefix' => ['10.0.0.0/-1'],
    'a prefix longer than the address' => ['10.0.0.0/33'],
    'two prefixes' => ['10.0.0.0/8/9'],
    'an address out of range' => ['300.1.1.1/8'],
]);

it('goes on to the next range when the first does not match', function () {
    expect(TrustedProxies::parse('192.168.0.0/16, 10.0.0.0/8')->contains('10.1.1.1'))->toBeTrue()
        ->and(TrustedProxies::parse('192.168.0.0/17, 10.0.0.0/9')->contains('10.1.1.1'))->toBeTrue();
});

it('never trusts what is no address', function (string $ip) {
    expect(TrustedProxies::parse('0.0.0.0/0, ::/0')->contains($ip))->toBeFalse();
})->with(['', 'nonsense', '10.0.0', '10.0.0.1/8', ' 10.0.0.1']);

it('reads an IPv4 visitor reported in IPv6 form as IPv4, and no other IPv6 address that way', function () {
    expect(TrustedProxies::pack('::ffff:10.1.2.3'))->toBe(inet_pton('10.1.2.3'))
        ->and(TrustedProxies::pack('::10.1.2.3'))->toBe(inet_pton('::10.1.2.3'))
        ->and(TrustedProxies::parse('10.0.0.0/8')->contains('::10.1.2.3'))->toBeFalse()
        ->and(TrustedProxies::pack('nonsense'))->toBeFalse();
});

it('stops at the first hop it cannot read: what is left of it may be forged', function () {
    $proxies = TrustedProxies::parse('10.0.0.0/8');

    expect($proxies->client('10.1.2.3', '1.1.1.1, nonsense, 10.9.9.9'))->toBe('10.9.9.9')
        ->and($proxies->client('10.1.2.3', '1.1.1.1, , 10.9.9.9'))->toBe('10.9.9.9')
        ->and($proxies->client('10.1.2.3', ' 198.51.100.7 ,10.9.9.9 '))->toBe('198.51.100.7');
});

it('reads the list of proxies from the environment, and trusts nobody without one', function () {
    $before = getenv('BFFORMS_TRUSTED_PROXIES');
    try {
        putenv('BFFORMS_TRUSTED_PROXIES');
        $none = TrustedProxies::fromEnvironment();
        putenv('BFFORMS_TRUSTED_PROXIES=10.0.0.0/8');
        $some = TrustedProxies::fromEnvironment();
    } finally {
        putenv($before === false ? 'BFFORMS_TRUSTED_PROXIES' : "BFFORMS_TRUSTED_PROXIES={$before}");
    }

    expect($none->contains('10.1.1.1'))->toBeFalse()
        ->and($some->contains('10.1.1.1'))->toBeTrue()
        ->and($some->contains('11.1.1.1'))->toBeFalse();
});
