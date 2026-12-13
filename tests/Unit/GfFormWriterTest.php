<?php

declare(strict_types=1);

use Bfforms\WordPress\Gf\GfFormWriter;

it('turns Gravity Forms conditional logic into the browser rule', function () {
    $field = ['conditionalLogic' => ['actionType' => 'hide', 'logicType' => 'any', 'rules' => [
        ['fieldId' => '10', 'operator' => 'is', 'value' => 'Pro'],
        ['fieldId' => '11.2', 'operator' => '>', 'value' => 5],
    ]]];

    expect(GfFormWriter::logicOf($field))->toBe(['action' => 'hide', 'match' => 'any', 'rules' => [
        ['field' => '10', 'op' => 'is', 'value' => 'Pro'],
        ['field' => '11.2', 'op' => '>', 'value' => '5'],
    ]]);
});

it('leaves a field without a rule the browser can evaluate alone', function (mixed $logic) {
    expect(GfFormWriter::logicOf(['conditionalLogic' => $logic]))->toBeNull();
})->with([
    'no logic' => [''],
    'no rules' => [['actionType' => 'show', 'logicType' => 'all', 'rules' => []]],
    'unknown operator' => [['rules' => [['fieldId' => '1', 'operator' => 'regex', 'value' => 'a']]]],
    'entry meta source' => [['rules' => [['fieldId' => 'created_by', 'operator' => 'is', 'value' => '1']]]],
]);
