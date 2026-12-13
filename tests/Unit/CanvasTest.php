<?php

declare(strict_types=1);

use Bfforms\Builder\Canvas;

function node(string $type, array $props = [], array $children = []): stdClass
{
    $n = new stdClass();
    $n->type = $type;
    $n->props = $props;
    $n->children = $children;

    return $n;
}

it('lists fields in document order with the page set by the breaks before them', function () {
    $canvas = node('bfforms_canvas', [], [
        node('row', [], [node('column', [], [node('bfforms_input', ['label' => 'A']), node('text'), node('bfforms_input', ['label' => 'B'])])]),
        node('row', [], [node('column', [], [node('bfforms_pagebreak')])]),
        node('row', [], [node('column', [], [node('bfforms_input', ['label' => 'C'])]), node('column', [], [node('bfforms_input', ['label' => 'D'])])]),
        // A nested Form keeps its own fields.
        node('row', [], [node('column', [], [node('bfforms_canvas', [], [node('bfforms_input', ['label' => 'X'])])])]),
    ]);

    expect(array_map(fn($f) => [$f['node']->props['label'], $f['page']], Canvas::fields($canvas)))
        ->toBe([['A', 1], ['B', 1], ['C', 2], ['D', 2]]);
});

it('finds the nearest Form among the ancestors', function () {
    $form = node('bfforms_canvas', ['form_id' => '7']);

    expect(Canvas::ancestor([node('column'), node('row'), $form]))->toBe($form)
        ->and(Canvas::ancestor([node('column')]))->toBeNull();
});

it('lets a builder edit win and takes the plugin value for everything else', function () {
    $snap = Canvas::encodeSnapshot(['label' => 'Name', 'field_required' => false, 'field_placeholder' => '', 'field_choices_text' => '']);
    // Builder changed the label; GF changed required and placeholder meanwhile.
    $props = ['label' => 'Full name', 'field_required' => false, 'field_placeholder' => '', 'field_choices_text' => '', Canvas::SNAPSHOT => $snap];
    $remote = ['label' => 'Name', 'field_required' => true, 'field_placeholder' => 'Ada', 'field_choices_text' => ''];

    expect(Canvas::merge($props, $remote))->toBe([
        'values' => ['label' => 'Full name', 'field_required' => true, 'field_placeholder' => 'Ada', 'field_choices_text' => ''],
        'changed' => ['label'],
    ]);
});

it('treats a field without a snapshot as new: every core value comes from the builder', function () {
    $props = ['label' => 'Email', 'field_required' => true, 'field_placeholder' => '', 'field_choices_text' => ''];

    expect(Canvas::merge($props, [])['changed'])->toBe(Canvas::CORE);
});

it('ignores line-ending and whitespace differences in choices', function () {
    $snap = Canvas::encodeSnapshot(['label' => 'T', 'field_required' => false, 'field_placeholder' => '', 'field_choices_text' => "A\nB"]);
    $props = ['label' => 'T', 'field_required' => false, 'field_placeholder' => '', 'field_choices_text' => "A\r\nB\n", Canvas::SNAPSHOT => $snap];

    expect(Canvas::merge($props, ['field_choices_text' => "A\nB\nC"] + $props)['values']['field_choices_text'])->toBe("A\nB\nC");
});

it('keeps the render stack balanced', function () {
    expect(Canvas::current())->toBeNull();
    Canvas::push(['form_key' => 'a']);
    Canvas::push(['form_key' => 'b']);
    expect(Canvas::current()['form_key'])->toBe('b');
    Canvas::pop();
    expect(Canvas::current()['form_key'])->toBe('a');
    Canvas::pop();
    expect(Canvas::current())->toBeNull();
});

it('starts a definition with one empty Form canvas named like the form', function () {
    $content = Canvas::starter('Contact "us"');
    expect($content)->toStartWith('<!-- {')->toEndWith('} -->');

    $layout = json_decode(substr($content, 5, -4));
    $canvas = Canvas::find($layout);

    expect($canvas->type)->toBe('bfforms_canvas')
        ->and($canvas->props->title)->toBe('Contact "us"')
        ->and(Canvas::fields($canvas))->toBe([]);
});

it('finds the first Form canvas of a layout, or none', function () {
    $first = node('bfforms_canvas', ['title' => 'A']);
    $layout = node('layout', [], [node('section', [], [node('row', [], [node('column', [], [node('text'), $first])])]), node('bfforms_canvas', ['title' => 'B'])]);

    expect(Canvas::find($layout))->toBe($first)
        ->and(Canvas::find(node('layout', [], [node('text')])))->toBeNull();
});
