<?php

declare(strict_types=1);

use Bfforms\Schema\Field;
use Bfforms\Submit\Submission;

/** A submission with one consent field and what the visitor sent for it ($values has no entry when absent). */
function answered(array $values, bool $inverted = false, string $type = 'consent'): Submission
{
    return new Submission('id1', 'cf7', '556', 'key1', [new Field('agree', $type, inverted: $inverted)], $values, 1_800_000_000);
}

it('takes a consent as given only when the box was ticked', function (array $values, bool $given) {
    expect(answered($values)->consented('agree'))->toBe($given);
})->with([
    'ticked' => [['agree' => '1'], true],
    'ticked, with the text of the box' => [['agree' => 'I agree'], true],
    'ticked, as a list' => [['agree' => ['1']], true],
    'not sent' => [[], false],
    'sent empty' => [['agree' => ''], false],
    'sent as 0' => [['agree' => '0'], false],
    'sent as an empty list' => [['agree' => []], false],
]);

it('never takes a box to refuse, or another kind of field, as a consent', function () {
    expect(answered(['agree' => '1'], inverted: true)->consented('agree'))->toBeFalse()
        ->and(answered(['agree' => '1'], type: 'checkbox')->consented('agree'))->toBeFalse()
        ->and(answered(['other' => '1'])->consented('other'))->toBeFalse();
});

it('is no replay unless it is told so', function () {
    expect(answered([])->replay)->toBeFalse();
});
