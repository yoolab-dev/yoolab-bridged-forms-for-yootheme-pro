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

it('starts the next page at a row holding a break, keeping the rest of that row on it', function () {
    $canvas = node('bfforms_canvas', [], [
        // A break in the first row has no page before it.
        node('row', [], [node('column', [], [node('bfforms_pagebreak'), node('bfforms_input', ['label' => 'A'])])]),
        // A field beside a break belongs to the new page; two breaks in one row count once.
        node('row', [], [node('column', [], [node('bfforms_input', ['label' => 'B']), node('bfforms_pagebreak')]), node('column', [], [node('bfforms_pagebreak')])]),
        node('row', [], [node('column', [], [node('bfforms_input', ['label' => 'C'])])]),
        // A nested Form's break is its own.
        node('row', [], [node('column', [], [node('bfforms_canvas', [], [node('bfforms_pagebreak')]), node('bfforms_native', ['label' => 'D'])])]),
    ]);

    expect(array_map(fn($f) => [$f['node']->props['label'], $f['page']], Canvas::fields($canvas)))
        ->toBe([['A', 1], ['B', 2], ['C', 2], ['D', 2]]);
});

it('lists the definitions a layout places', function () {
    $layout = node('layout', [], [
        node('section', [], [node('row', [], [node('column', [], [
            node('bfforms_form_ref', ['definition' => '12']),
            node('bfforms_form_ref', ['definition' => '']),
            node('headline', ['definition' => '99']),
        ])])]),
        (object) ['type' => 'bfforms_form_ref', 'props' => (object) ['definition' => '7']],
    ]);

    expect(Canvas::references($layout))->toBe(['12', '7']);
});

it('finds the nearest Form among the ancestors', function () {
    $form = node('bfforms_canvas', ['form_id' => '7']);

    expect(Canvas::ancestor([node('column'), node('row'), $form]))->toBe($form)
        ->and(Canvas::ancestor([node('column')]))->toBeNull();
});

it('lets a builder edit win and takes the plugin value for everything else', function () {
    $base = array_fill_keys(Canvas::CORE, '');
    $snap = Canvas::encodeSnapshot(['label' => 'Name', 'field_required' => false] + $base);
    // Builder changed the label; GF changed required and placeholder meanwhile.
    $props = ['label' => 'Full name', 'field_required' => false] + $base + [Canvas::SNAPSHOT => $snap];
    $remote = ['label' => 'Name', 'field_required' => true, 'field_placeholder' => 'Ada'] + $base;

    $merged = Canvas::merge($props, $remote);
    expect($merged['values'])->toBe(['label' => 'Full name', 'field_required' => true, 'field_placeholder' => 'Ada'] + $base)
        ->and($merged['changed'])->toBe(['label'])
        ->and($merged['conflicts'])->toBe([]);
});

it('reports an option both sides changed: the builder wins, the plugin value is kept for the notice', function () {
    $base = array_fill_keys(Canvas::CORE, '');
    $props = ['label' => 'Builder label'] + $base + [Canvas::SNAPSHOT => Canvas::encodeSnapshot(['label' => 'Old'] + $base)];

    $merged = Canvas::merge($props, ['label' => 'GF label'] + $base);
    expect($merged['values']['label'])->toBe('Builder label')
        ->and($merged['conflicts'])->toBe(['label' => ['plugin' => 'GF label', 'builder' => 'Builder label']]);
});

it('treats a field without a snapshot as new: every core value comes from the builder', function () {
    $props = ['label' => 'Email', 'field_required' => true, 'field_placeholder' => '', 'field_choices_text' => ''];

    expect(Canvas::merge($props, [])['changed'])->toBe(Canvas::CORE);
});

it('ignores line-ending and whitespace differences in choices', function () {
    $base = array_fill_keys(Canvas::CORE, '');
    $snap = Canvas::encodeSnapshot(['label' => 'T', 'field_choices_text' => "A\nB"] + $base);
    $props = ['label' => 'T', 'field_choices_text' => "A\r\nB\n"] + $base + [Canvas::SNAPSHOT => $snap];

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

it('starts a definition bound to the plugin picked on the Forms screen, or to none', function () {
    $canvas = fn(string $content) => Canvas::find(json_decode(substr($content, 5, -4)));

    expect($canvas(Canvas::starter('A', 'cf7'))->props->provider)->toBe('cf7')
        ->and(isset($canvas(Canvas::starter('A'))->props->provider))->toBeFalse();
});

it('finds the first Form canvas of a layout, or none', function () {
    $first = node('bfforms_canvas', ['title' => 'A']);
    $layout = node('layout', [], [node('section', [], [node('row', [], [node('column', [], [node('text'), $first])])]), node('bfforms_canvas', ['title' => 'B'])]);

    expect(Canvas::find($layout))->toBe($first)
        ->and(Canvas::find(node('layout', [], [node('text')])))->toBeNull();
});

it('names a field after its label in the builder tree, never over a name the editor typed', function () {
    $field = node('bfforms_input', ['label' => 'Email']);
    Canvas::autoName($field);
    expect($field->name)->toBe('Email');

    $field->props['label'] = 'Work email';
    Canvas::autoName($field);
    expect($field->name)->toBe('Work email');

    $field->name = 'Contact address';
    $field->props['label'] = 'Email again';
    Canvas::autoName($field);
    expect($field->name)->toBe('Contact address');
});

it('imports a plugin form as rows, page breaks between pages, unmodelled fields as Plugin fields', function () {
    $core = ['label' => 'Email', 'field_required' => true, 'field_placeholder' => '', 'field_choices_text' => '', 'field_default' => '', 'field_accept_text' => '', 'field_maxmb' => '', 'field_multiple' => false, 'field_maxfiles' => ''];
    $content = Canvas::imported('Survey', 'cf7', '7', [
        [['id' => '1', 'label' => 'Email', 'required' => true, 'kind' => 'email', 'core' => $core, 'type' => 'email']],
        [['id' => '3', 'label' => 'Items', 'required' => true, 'kind' => '', 'core' => [], 'type' => 'list']],
    ], 'k1');
    $canvas = Canvas::find(json_decode(substr($content, 5, -4)));
    $fields = Canvas::fields($canvas);

    expect($canvas->props->form_id)->toBe('7')
        ->and($canvas->props->form_key)->toBe('k1')
        // Bound to the plugin it came from, as if already synced with it.
        ->and($canvas->props->provider)->toBe('cf7')
        ->and($canvas->props->synced_provider)->toBe('cf7')
        ->and(count($canvas->children))->toBe(3)
        ->and($canvas->children[1]->children[0]->children[0]->type)->toBe('bfforms_pagebreak')
        ->and(array_map(fn($f) => [$f['node']->type, $f['page']], $fields))->toBe([['bfforms_input', 1], ['bfforms_native', 2]])
        ->and($fields[0]['node']->name)->toBe('Email')
        ->and($fields[1]['node']->props['plugin_type'])->toBe('list');

    // Snapshot equals the plugin values: the first sync sees no builder edit.
    $props = (array) $fields[0]['node']->props;
    expect(Canvas::merge($props, $core)['values']['label'])->toBe('Email')
        ->and(Canvas::merge($props, $core)['conflicts'])->toBe([]);
});
