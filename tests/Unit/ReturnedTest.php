<?php

declare(strict_types=1);

use Bfforms\Submit\Returned;

it('puts the answer into the page address and takes an older one out', function (string $page, string $expected) {
    expect(Returned::address($page, 'sent', 'k1'))->toBe($expected);
})->with([
    'first time' => ['https://site.test/contact/', 'https://site.test/contact/?bf_status=sent&bf_form=k1#bf-k1'],
    'again' => ['https://site.test/contact/?bf_status=invalid&bf_form=k0', 'https://site.test/contact/?bf_status=sent&bf_form=k1#bf-k1'],
    'among others' => ['https://site.test/?page_id=7&bf_status=invalid&bf_form=k0&x=1', 'https://site.test/?page_id=7&x=1&bf_status=sent&bf_form=k1#bf-k1'],
    'a name that only ends alike' => ['https://site.test/?my_bf_form=2', 'https://site.test/?my_bf_form=2&bf_status=sent&bf_form=k1#bf-k1'],
]);

it('shows the answer on the form it belongs to only', function () {
    expect(Returned::to('k1', ['bf_form' => 'k1', 'bf_status' => 'sent'], 'Thanks!')?->message)->toBe('Thanks!')
        ->and(Returned::to('k1', ['bf_form' => 'k1', 'bf_status' => 'invalid'], 'Thanks!')?->sent)->toBeFalse()
        ->and(Returned::to('k1', ['bf_form' => 'k1', 'bf_status' => '<b>'])?->message)->toBe('The form could not be sent. Please try again later.')
        ->and(Returned::to('k1', ['bf_form' => 'k2', 'bf_status' => 'sent']))->toBeNull()
        ->and(Returned::to('k1', ['bf_form' => 'k1', 'bf_status' => ['x']]))->toBeNull()
        ->and(Returned::to('', ['bf_form' => '', 'bf_status' => 'sent']))->toBeNull();
});
