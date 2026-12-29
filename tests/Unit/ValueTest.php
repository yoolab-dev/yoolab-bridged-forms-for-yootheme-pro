<?php

declare(strict_types=1);

use Bfforms\Value;

it('reads text and numbers from anything', function () {
    expect(array_map(Value::text(...), ['a', 5, true, null, ['x'], new stdClass()]))->toBe(['a', '5', '1', '', '', ''])
        ->and(Value::text(null, 'text'))->toBe('text')
        ->and(array_map(Value::int(...), ['12', 7, 'x', null, []]))->toBe([12, 7, 0, 0, 0]);
});

it('reads maps from arrays and decoded objects, and drops what is not one', function () {
    $object = json_decode('{"a":{"b":1},"c":"text"}');

    expect(Value::map($object)['c'])->toBe('text')
        ->and(Value::maps($object))->toBe(['a' => ['b' => 1]])
        ->and(Value::maps([3 => ['id' => 1], 'x', null]))->toBe([3 => ['id' => 1]])
        ->and(Value::map('text'))->toBe([])->and(Value::maps(null))->toBe([]);
});
