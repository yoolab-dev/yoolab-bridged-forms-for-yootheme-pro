<?php

declare(strict_types=1);

use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriters;
use Bfforms\WordPress\Fluent\FluentForm;
use Bfforms\WordPress\Fluent\FluentFormWriter;

require_once __DIR__ . '/../Support/FluentFakes.php';

if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://site.test/wp-admin/' . $path;
    }
}

/** @param array<string, mixed> $props */
function ffInput(string $kind, array $props = []): stdClass
{
    $node = new stdClass();
    $node->type = Canvas::INPUT;
    $node->props = ['field_kind' => $kind] + $props;

    return $node;
}

function ffNative(string $fieldId): stdClass
{
    $node = new stdClass();
    $node->type = Canvas::NATIVE;
    $node->props = ['field_id' => $fieldId];

    return $node;
}

/** @return list<array{node: stdClass, page: int}> */
function ffNodes(stdClass ...$nodes): array
{
    return array_map(static fn(stdClass $n): array => ['node' => $n, 'page' => 1], $nodes);
}

/** @param list<array<string, mixed>> $fields each top-level element: its name, or what it is */
function ffOrder(array $fields): array
{
    return array_map(static fn(array $f): string => FluentForm::name($f) ?: $f['element'], $fields);
}

/** The element as the builder holds it after a save: all core values and their snapshot. */
function ffSaved(FluentFormWriter $writer, string $formId, string $name, string $kind, array $edits = []): stdClass
{
    $core = $writer->read($formId, $name);

    return ffInput($kind, $edits + ['field_id' => $name, Canvas::SNAPSHOT => Canvas::encodeSnapshot($core)] + $core);
}

it('creates a form from the layout with Fluent Forms own element definitions', function () {
    $ff = fakeFluentWriter();
    $writer = new FluentFormWriter($ff);
    $name = ffInput('name', ['label' => 'Your name', 'field_required' => true]);
    $email = ffInput('email', ['label' => 'Email', 'field_required' => true, 'field_placeholder' => 'you@site']);
    $plan = ffInput('radio', ['label' => 'Plan für alle', 'field_choices_text' => "Basic\nPro|pro"]);
    $agree = ffInput('consent', ['label' => 'I agree', 'field_required' => true]);
    $ref = ffInput('hidden', ['label' => 'Ref', 'field_default' => 'landing', 'field_required' => true]);
    $topic = ffInput('select', ['label' => 'Topic', 'field_choices_text' => "A\nB", 'field_placeholder' => 'Choose']);

    $result = $writer->sync('', 'Contact', ffNodes($name, $email, $plan, $agree, $ref, $topic), 'key-1');
    $form = $ff->forms[101];
    [$n, $e, $p, $a, $r, $t] = $form['data']['fields'];

    expect([$result['id'], $result['unplaced'], $result['overwritten']])->toBe(['101', [], []])
        ->and([$form['title'], $form['owner']])->toBe(['Contact', 'key-1'])
        ->and(ffOrder($form['data']['fields']))->toBe(['names', 'email', 'plan_fur_alle', 'i_agree', 'ref', 'topic'])
        ->and($form['data'])->toHaveKey('submitButton')
        ->and($n['settings']['admin_field_label'])->toBe('Your name')
        ->and(array_map(fn($part) => $part['settings']['validation_rules']['required']['value'] ?? null, $n['fields']))->toMatchArray(['first_name' => true, 'last_name' => true])
        ->and([$e['attributes']['placeholder'], $e['settings']['validation_rules']['required']['value'], $e['settings']['validation_rules']['email']['value']])->toBe(['you@site', true, true])
        ->and($p['settings']['advanced_options'])->toBe([
            ['label' => 'Basic', 'value' => 'Basic', 'calc_value' => '', 'image' => ''],
            ['label' => 'Pro', 'value' => 'pro', 'calc_value' => '', 'image' => ''],
        ])
        ->and([$a['element'], $a['settings']['tnc_html'], $a['settings']['validation_rules']['required']['value']])->toBe(['gdpr_agreement', 'I agree', true])
        ->and([$r['attributes']['value'], $r['settings']['admin_field_label']])->toBe(['landing', 'Ref'])
        // A hidden field has no "required" in Fluent Forms.
        ->and($r['settings'])->not->toHaveKey('validation_rules')
        ->and($t['settings']['placeholder'])->toBe('Choose')
        ->and(array_unique(array_column($form['data']['fields'], 'uniqElKey')))->toHaveCount(6)
        ->and($name->props['field_id'])->toBe('names')
        ->and($plan->props)->toMatchArray(['field_id' => 'plan_fur_alle', 'field_choices_text' => "Basic\nPro|pro"])
        ->and($ref->props['field_required'])->toBeFalse()
        ->and($writer->nameInputs('names'))->toBe(['names.first_name', 'names.last_name'])
        ->and($writer->inputName('101', 'names'))->toBe('names');
});

it('gives every new field a name of its own', function () {
    $ff = fakeFluentWriter([7 => ffFormOf(7, [ffEl('input_text', 'City')])]);
    $nodes = [
        ffInput('text', ['label' => 'City']),
        ffInput('text', ['label' => 'city!']),
        ffInput('email', ['label' => 'Work mail']),
        ffInput('email', ['label' => 'Work mail']),
        ffInput('name', ['label' => 'You']),
        ffInput('name', ['label' => 'You']),
        ffInput('text', ['label' => '2nd line']),
        ffInput('text', ['label' => '***']),
        ffInput('text', ['label' => str_repeat('long name ', 9)]),
    ];
    (new FluentFormWriter($ff))->sync('7', 'T', ffNodes(...$nodes), 'k');

    expect(array_map(fn($n) => $n->props['field_id'], $nodes))->toBe([
        'city_2', 'city_3', 'email', 'work_mail', 'names', 'you', 'field_2nd_line', 'field', 'long_name_long_name_long_name_long_name',
    ]);
});

it('reads edits made in Fluent Forms back and keeps the keys the builder does not model', function () {
    $company = ffEl('input_text', 'company', ['label' => 'Company', 'help_message' => 'As registered', 'unique_validation_message' => 'u'], ['maxlength' => '40']);
    $topic = ffEl('select', 'topic', ['label' => 'Topic', 'advanced_options' => [['label' => 'Sales', 'value' => 'sales', 'calc_value' => '3', 'image' => '']]]);
    $ff = fakeFluentWriter([7 => ffFormOf(7, [$company, $topic])]);
    $node = ffSaved(new FluentFormWriter($ff), '7', 'company', 'text', ['field_placeholder' => 'ACME']);

    // Meanwhile, in Fluent Forms.
    $ff->forms[7]['data']['fields'][0]['settings']['label'] = 'Company name';
    $ff->forms[7]['data']['fields'][0]['settings']['validation_rules']['required'] = ['value' => true, 'message' => 'Own words'];
    $result = (new FluentFormWriter($ff))->sync('7', 'T', ffNodes($node), 'k');
    $f = $ff->forms[7]['data']['fields'];

    expect([$f[0]['settings']['label'], $f[0]['settings']['help_message'], $f[0]['attributes']])->toBe(['Company name', 'As registered', ['name' => 'company', 'maxlength' => '40', 'value' => '', 'placeholder' => 'ACME']])
        ->and($f[0]['settings']['validation_rules']['required'])->toBe(['value' => true, 'message' => 'Own words'])
        ->and($node->props)->toMatchArray(['label' => 'Company name', 'field_required' => true, 'field_placeholder' => 'ACME'])
        ->and($result['overwritten'])->toBe([])
        // Topic has no element here: kept as it is, and told to the editor.
        ->and($f[1])->toBe($topic)
        ->and(array_column($result['unplaced'], 'id'))->toBe(['topic']);
});

it('tells which Fluent Forms edit a builder edit replaced', function () {
    $ff = fakeFluentWriter([7 => ffFormOf(7, [ffEl('input_text', 'city', ['label' => 'City'])])]);
    $node = ffSaved(new FluentFormWriter($ff), '7', 'city', 'text', ['label' => 'Town', 'field_required' => true]);
    $ff->forms[7]['data']['fields'][0]['settings']['label'] = 'Place';

    expect((new FluentFormWriter($ff))->sync('7', 'T', ffNodes($node), 'k')['overwritten'])
        ->toBe([['field' => 'Town', 'option' => 'label', 'plugin' => 'Place', 'builder' => 'Town']])
        ->and($ff->forms[7]['data']['fields'][0]['settings']['label'])->toBe('Town');
});

it('leaves a label with HTML, a choice with settings and an optional last name alone until the builder changes them', function () {
    $terms = ffEl('terms_and_condition', 'terms', ['tnc_html' => 'I agree to the <a href="/terms">terms</a>'], [], ['required' => true]);
    $size = ffEl('input_radio', 'size', ['advanced_options' => [['label' => 'S', 'value' => 's', 'calc_value' => '5', 'image' => 's.png'], ['label' => 'L', 'value' => 'l', 'calc_value' => '9', 'image' => 'l.png']]]);
    $names = ffStored()['fields'][0];
    $ff = fakeFluentWriter([7 => ffFormOf(7, [$terms, $size, $names])]);
    $writer = new FluentFormWriter($ff);
    $nodes = [ffSaved($writer, '7', 'terms', 'consent'), ffSaved($writer, '7', 'size', 'radio'), ffSaved($writer, '7', 'names', 'name')];

    $writer->sync('7', 'T', ffNodes(...$nodes), 'k');
    expect($ff->forms[7]['data']['fields'][0]['settings']['tnc_html'])->toContain('<a href="/terms">')
        ->and($ff->forms[7]['data']['fields'][0]['element'])->toBe('terms_and_condition')
        ->and($ff->forms[7]['data']['fields'][1]['settings'])->toBe($size['settings'])
        // First required, last not: the element's one switch says "no", and changes neither.
        ->and($nodes[2]->props['field_required'])->toBeFalse()
        ->and($ff->forms[7]['data']['fields'][2])->toBe($names);

    $nodes[0]->props['label'] = 'I accept';
    $nodes[1]->props['field_choices_text'] = "Large|l\n\nM\nS|s";
    $nodes[2]->props['field_required'] = true;
    $writer->sync('7', 'T', ffNodes(...$nodes), 'k');
    $f = $ff->forms[7]['data']['fields'];

    expect($f[0]['settings']['tnc_html'])->toBe('I accept')
        ->and($f[1]['settings']['advanced_options'])->toBe([
            ['label' => 'Large', 'value' => 'l', 'calc_value' => '9', 'image' => 'l.png'],
            ['label' => 'M', 'value' => 'M', 'calc_value' => '', 'image' => ''],
            ['value' => 's', 'label' => 'S', 'calc_value' => '5', 'image' => 's.png'],
        ])
        ->and($f[2]['fields']['last_name']['settings']['validation_rules']['required'])->toMatchArray(['value' => true, 'message' => 'This field is required'])
        ->and($f[2]['fields']['middle_name'])->toBe($names['fields']['middle_name']);
});

it('keeps text that HTML would read as something else', function () {
    $ff = fakeFluentWriter();
    $writer = new FluentFormWriter($ff);
    $label = 'Age <18 & "q" &amp; C:\\new';
    $nodes = [ffInput('text', ['label' => $label]), ffInput('radio', ['label' => 'A & B', 'field_choices_text' => "Under <18\n<b>x</b>|x\nR & D"])];
    $writer->sync('', 'T', ffNodes(...$nodes), 'k');
    [$age, $pick] = $ff->forms[101]['data']['fields'];

    expect([$nodes[0]->props['label'], $nodes[1]->props['field_choices_text']])->toBe([$label, "Under <18\n<b>x</b>|x\nR & D"])
        ->and([$age['settings']['label'], $pick['settings']['label']])->toBe(['Age &lt;18 &amp; "q" &amp;amp; C:\\new', 'A & B'])
        ->and(array_column($pick['settings']['advanced_options'], 'label', 'value'))->toBe(['Under <18' => 'Under &lt;18', 'x' => '&lt;b&gt;x&lt;/b&gt;', 'R & D' => 'R & D']);

    $before = $ff->forms[101]['data'];
    $writer->sync('101', 'T', ffNodes(...$nodes), 'k');
    expect($ff->forms[101]['data'])->toBe($before);
});

it('converts a field in place when its kind changes, keeping its name and what means the same', function () {
    $logic = ['status' => true, 'type' => 'any', 'conditions' => [['field' => 'email', 'operator' => '=', 'value' => 'x']]];
    $ff = fakeFluentWriter([7 => ffFormOf(7, [ffEl('input_text', 'budget', ['label' => 'Budget', 'container_class' => 'wide', 'prefix_label' => '€', 'conditional_logics' => $logic])])]);
    $node = ffSaved(new FluentFormWriter($ff), '7', 'budget', 'number');

    (new FluentFormWriter($ff))->sync('7', 'T', ffNodes($node), 'k');
    $f = $ff->forms[7]['data']['fields'][0];

    expect([$f['element'], $f['attributes']['name'], $f['attributes']['type'], $f['uniqElKey']])->toBe(['input_number', 'budget', 'number', 'el_budget'])
        ->and([$f['settings']['container_class'], $f['settings']['conditional_logics'], $f['settings']['label'], $f['settings']['prefix_label']])->toBe(['wide', $logic, 'Budget', ''])
        ->and($node->props['field_id'])->toBe('budget');
});

it('puts fields in the layout\'s order; texts move with the field after them, columns stay whole', function () {
    $ff = fakeFluentWriter([7 => ffFormOf(7, [
        ffEl('section_break', ''),
        ffEl('input_text', 'a'),
        ffContainer([[ffEl('input_text', 'b'), ffEl('custom_html', '')], [ffEl('input_text', 'c')]]),
        ffEl('input_text', 'd'),
        ffEl('turnstile', 'cf-turnstile-response'),
    ])]);
    $writer = new FluentFormWriter($ff);
    $nodes = array_map(static fn(string $n): stdClass => ffSaved($writer, '7', $n, 'text'), ['d', 'c', 'a', 'b']);
    $nodes[3]->props['label'] = 'New B';
    $new = ffInput('text', ['label' => 'E']);

    $writer->sync('7', 'T', ffNodes(...[...$nodes, $new]), 'k');
    $f = $ff->forms[7]['data']['fields'];

    expect(ffOrder($f))->toBe(['d', 'container', 'section_break', 'a', 'e', 'cf-turnstile-response'])
        ->and(array_map(fn($c) => ffOrder($c['fields']), $f[1]['columns']))->toBe([['b', 'custom_html'], ['c']])
        ->and($f[1]['columns'][0]['width'])->toBe(50)
        ->and($f[1]['columns'][0]['fields'][0]['settings']['label'])->toBe('New B');

    // A second save changes nothing.
    $before = $ff->forms[7]['data'];
    $writer->sync('7', 'T', ffNodes(...[...$nodes, $new]), 'k');
    expect($ff->forms[7]['data'])->toBe($before);
});

it('moves a Plugin field with its element, and says when it is gone', function () {
    $address = ffEl('address', 'address_1', ['label' => 'Address', 'x' => 1]);
    $ff = fakeFluentWriter([7 => ffFormOf(7, [$address, ffEl('input_text', 'a')], ['owner' => ''])]);
    $writer = new FluentFormWriter($ff);
    $writer->claim('7', 'k');
    $here = ffNative('address_1');
    $gone = ffNative('phone_9');

    $writer->sync('7', 'T', ffNodes(ffSaved($writer, '7', 'a', 'text'), $here, $gone), 'k');

    expect($ff->forms[7]['owner'])->toBe('k')
        ->and(ffOrder($ff->forms[7]['data']['fields']))->toBe(['a', 'address_1'])
        ->and($ff->forms[7]['data']['fields'][1])->toBe($address)
        ->and($here->props)->toMatchArray(['plugin_type' => 'address', 'label' => 'Address', 'field_required' => false])
        ->and($gone->props['sync_missing'])->toBeTrue();
});

it('fills the elements from what Fluent Forms stored, not from what was sent', function () {
    $ff = fakeFluentWriter();
    // A user who may not write HTML: Fluent Forms cleans labels, and could rename a field.
    $ff->clean = static function (array $data): array {
        $data['fields'][0]['settings']['label'] = 'Cleaned';
        $data['fields'][0]['attributes']['name'] = 'renamed';

        return $data;
    };
    $node = ffInput('text', ['label' => '<b>City</b>']);
    (new FluentFormWriter($ff))->sync('', 'T', ffNodes($node), 'k');

    expect([$node->props['label'], $node->props['field_id']])->toBe(['Cleaned', 'renamed'])
        ->and(json_decode($node->props[Canvas::SNAPSHOT], true)['label'] ?? null)->toBe('Cleaned');
});

it('refuses a save that needs Fluent Forms Pro, before writing', function () {
    $ff = fakeFluentWriter();
    $fields = [...ffNodes(ffInput('text', ['label' => 'Name']), ffInput('tel', ['label' => 'Phone']), ffInput('file')), ['node' => ffInput('text', ['label' => 'Later']), 'page' => 2]];

    expect(fn() => (new FluentFormWriter($ff))->sync('', 'T', $fields, 'k'))
        ->toThrow(RuntimeException::class, 'the free Fluent Forms cannot store these: Phone, file, Page break')
        ->and($ff->forms)->toBe([]);
});

it('offers in the builder only what the free Fluent Forms stores', function () {
    $writer = new FluentFormWriter(fakeFluentWriter());

    expect((new FormWriters($writer))->kinds())->toBe(['text', 'email', 'url', 'textarea', 'number', 'select', 'radio', 'checkbox', 'consent', 'date', 'name', 'hidden'])
        ->and((new FormWriters($writer))->pages())->toBeFalse()
        ->and($writer->postsChoiceText())->toBeFalse()
        ->and([$writer->provider(), $writer->label()])->toBe(['fluentform', 'Fluent Forms']);
});

it('refuses to write without a key, without permission, or a form another layout owns', function () {
    $ff = fakeFluentWriter([7 => ffFormOf(7, [], ['owner' => 'other'])]);
    $writer = new FluentFormWriter($ff);
    $fields = ffNodes(ffInput('text', ['label' => 'A']));

    expect(fn() => $writer->sync('7', 'T', $fields, ''))->toThrow(RuntimeException::class, 'no key')
        ->and(fn() => $writer->sync('7', 'T', $fields, 'mine'))->toThrow(RuntimeException::class, 'not linked to this layout')
        ->and(fn() => $writer->claim('9', 'mine'))->toThrow(RuntimeException::class, 'does not exist');

    $ff->edit = $ff->create = false;
    expect(fn() => $writer->sync('7', 'T', $fields, 'other'))->toThrow(RuntimeException::class, 'not allowed to edit')
        ->and(fn() => $writer->sync('', 'T', $fields, 'mine'))->toThrow(RuntimeException::class, 'not allowed to create')
        ->and(fn() => $writer->claim('7', 'mine'))->toThrow(RuntimeException::class, 'not allowed to edit')
        ->and([$ff->updates, array_keys($ff->forms), $ff->forms[7]['owner']])->toBe([0, [7], 'other']);
});

it('stays away from a Fluent Forms that is too old, and says so', function () {
    $ff = fakeFluentWriter([7 => ffFormOf(7, [ffEl('input_text', 'a')])], '6.1.4');
    $writer = new FluentFormWriter($ff);

    expect($writer->active())->toBeFalse()
        ->and($writer->forms())->toBe([])
        ->and($writer->describe('7'))->toBeNull()
        ->and($writer->read('7', 'a'))->toBeNull()
        ->and(fn() => $writer->sync('7', 'T', ffNodes(ffInput('text')), 'k'))->toThrow(RuntimeException::class, 'Fluent Forms 6.1.4 is too old: update it to 7.0.0')
        ->and($writer->advice('7'))->toHaveCount(1)
        ->and($writer->advice('7')[0]['text'])->toContain('too old')
        ->and($writer->advice('7')[0]['url'])->toEndWith('plugins.php')
        ->and((new FluentFormWriter(fakeFluentWriter([], null)))->outdated())->toBe('')
        ->and((new FluentFormWriter(fakeFluentWriter([], '7.0.0')))->active())->toBeTrue();
});

it('tells the editor when nobody gets a mail, or the form cannot be sent', function () {
    $ff = fakeFluentWriter([7 => ffFormOf(7, [])]);
    $writer = new FluentFormWriter($ff);
    $silent = $writer->advice('7');
    $ff->mails = true;
    $ff->forms[8] = ffFormOf(8, [], ['problem' => 'It asks for a payment.']);

    expect($silent)->toHaveCount(1)
        ->and($silent[0]['text'])->toContain('Nobody gets an email')
        ->and($silent[0]['url'])->toContain('form_id=7')
        ->and($writer->advice('7'))->toBe([])
        ->and(array_column($writer->advice('8'), 'text'))->toBe(['It asks for a payment.'])
        ->and($writer->advice('99'))->toBe([])
        ->and($writer->advice(''))->toBe([]);
});

it('names the fields that only Fluent Forms could fill in', function () {
    $ff = fakeFluentWriter([7 => ffFormOf(7, [
        ffEl('input_hidden', 'page_id', ['label' => '', 'admin_field_label' => 'Page'], ['value' => '{embed_post.ID}']),
        ffContainer([[ffEl('input_email', 'email', ['label' => ''], ['value' => '{user.user_email}'])]]),
        ffEl('input_text', 'city', [], ['value' => 'Porto']),
    ])]);
    $ff->mails = true;

    expect(array_column((new FluentFormWriter($ff))->advice('7'), 'text'))->toBe(['Fluent Forms fills these in when it shows its own form; in this one they start empty: Page, email']);
});

it('describes a form on one page, with fields it does not model as Plugin fields', function () {
    $writer = new FluentFormWriter(fakeFluentWriter([7 => ffFormOf(7, ffStored()['fields'], ['title' => 'All types'])]));
    $form = $writer->describe('7');

    expect($form['title'])->toBe('All types')
        ->and($form['pages'])->toHaveCount(1)
        ->and(array_map(fn($f) => $f['id'] . '=' . $f['kind'], $form['pages'][0]))->toBe([
            'names=name', 'email=email', 'subject=text', 'website=url', 'message=textarea', 'seats=number', 'topic=select', 'days=',
            'size=radio', 'extras=checkbox', 'day=date', 'meeting=date', 'campaign=hidden', 'page_id=', 'terms=consent', 'privacy=consent',
            'heard=', 'address_1=', 'vat=text', 'email_repeat=email', 'pro_phone=', 'pro_input_file=', 'pro_ratings=', 'pro_input_password=',
        ])
        ->and($writer->editUrl('7'))->toEndWith('admin.php?page=fluent_forms&route=editor&form_id=7')
        ->and($writer->entriesUrl('7'))->toEndWith('route=entries&form_id=7')
        ->and([$writer->editUrl('x'), $writer->entriesUrl('')])->toBe(['', '']);
});

it('leaves a field it cannot show whole to Fluent Forms', function (array $element) {
    $writer = new FluentFormWriter(fakeFluentWriter([7 => ffFormOf(7, [$element])]));

    expect($writer->describe('7')['pages'][0][0]['kind'])->toBe('');
})->with([
    'terms without a tick box' => [ffEl('terms_and_condition', 'x', ['has_checkbox' => false])],
    'a time' => [ffEl('input_date', 'x', ['date_format' => 'H:i'])],
    'a calculation' => [ffEl('input_number', 'x', ['calculation_settings' => ['status' => true]])],
    'no last name' => [['element' => 'input_name', 'attributes' => ['name' => 'x'], 'settings' => [], 'fields' => ['first_name' => ['settings' => ['visible' => true]], 'last_name' => ['settings' => ['visible' => false]]]]],
    'a middle name that is asked for' => [['element' => 'input_name', 'attributes' => ['name' => 'x'], 'settings' => [], 'fields' => ['first_name' => ['settings' => ['visible' => true]], 'middle_name' => ['settings' => ['visible' => true, 'validation_rules' => ['required' => ['value' => true]]]], 'last_name' => ['settings' => ['visible' => true]]]]],
]);

/** A form where "x" has these conditions, next to fields to compare with. */
function ffLogic(array $logic, array $box = []): ?array
{
    $fields = [
        ffEl('select', 'topic', ['advanced_options' => [['label' => 'Sales', 'value' => 'sales']]]),
        ffEl('input_text', 'city'),
        ffEl('input_number', 'seats'),
        ffEl('input_date', 'day'),
        ffEl('gdpr_agreement', 'ok'),
        ffStored()['fields'][0],
        ffContainer([[ffEl('input_text', 'x', ['conditional_logics' => $logic])]], ['conditional_logics' => $box]),
    ];

    return (new FluentFormWriter(fakeFluentWriter([7 => ffFormOf(7, $fields)])))->logic('7', 'x');
}

/** @param array{0: string, 1: string, 2: mixed} ...$rules */
function ffRules(string $type, array ...$rules): array
{
    return ['status' => true, 'type' => $type, 'conditions' => array_map(static fn(array $r): array => ['field' => $r[0], 'operator' => $r[1], 'value' => $r[2]], $rules)];
}

it('turns conditions into the browser rule, as strict about case as Fluent Forms', function () {
    $rule = static fn(string $field, string $op, string $value): array => ['field' => $field, 'op' => $op, 'value' => $value, 'exact' => true];

    expect(ffLogic(ffRules('any', ['topic', '=', 'sales'], ['city', 'startsWith', 'P'])))
        ->toBe(['action' => 'show', 'match' => 'any', 'rules' => [$rule('topic', 'is', 'sales'), $rule('city', 'starts_with', 'P')]])
        ->and(ffLogic(ffRules('all', ['names[last_name]', '!=', 'X'], ['seats', '>', '3'], ['ok', '=', 'on'])))
        ->toBe(['action' => 'show', 'match' => 'all', 'rules' => [$rule('names.last_name', 'isnot', 'X'), $rule('seats', '>', '3'), $rule('ok', 'is', '1')]])
        // An unfinished condition counts for nothing, as there.
        ->and(ffLogic(ffRules('all', ['city', 'contains', 'o'], ['', '=', 'x'], ['topic', '', 'x']))['rules'])->toBe([$rule('city', 'contains', 'o')])
        ->and(ffLogic(['status' => false] + ffRules('any', ['topic', '=', 'sales'])))->toBeNull()
        ->and(ffLogic([]))->toBeNull();
});

it('joins groups and the conditions of the columns around a field', function () {
    $group = static fn(array ...$groups): array => ['status' => true, 'type' => 'group', 'condition_groups' => array_map(static fn(array $g): array => ['rules' => ffRules('', ...$g)['conditions']], $groups)];

    expect(ffLogic($group([['topic', '=', 'a']], [['city', '=', 'b']]))['match'])->toBe('any')
        ->and(ffLogic($group([['topic', '=', 'a'], ['city', '=', 'b']]))['match'])->toBe('all')
        ->and(ffLogic($group([['topic', '=', 'a'], ['city', '=', 'b']], [['city', '=', 'c']])))->toBeNull()
        ->and(ffLogic(ffRules('any', ['city', '=', 'b']), ffRules('any', ['topic', '=', 'a'])))->toMatchArray(['match' => 'all'])
        ->and(ffLogic(ffRules('any', ['city', '=', 'b']), ffRules('any', ['topic', '=', 'a']))['rules'])->toHaveCount(2)
        ->and(ffLogic([], ffRules('any', ['topic', '=', 'a'], ['city', '=', 'b'])))->toMatchArray(['match' => 'any'])
        // "a or b" and then "c": no single rule says that.
        ->and(ffLogic(ffRules('any', ['seats', '=', '1']), ffRules('any', ['topic', '=', 'a'], ['city', '=', 'b'])))->toBeNull();
});

it('leaves a condition the browser cannot judge to Fluent Forms', function (array $logic) {
    expect(ffLogic($logic))->toBeNull();
})->with([
    'another operator' => [ffRules('any', ['city', 'doNotContains', 'x'])],
    'a field that is gone' => [ffRules('any', ['ghost', '=', 'x'])],
    'a date' => [ffRules('any', ['day', '=', '01/01/2027'])],
    'code in the value' => [ffRules('any', ['city', '=', '{get.city}'])],
    'a list' => [ffRules('any', ['city', '=', ['a']])],
    'a size that is no number' => [ffRules('any', ['seats', '>', 'many'])],
    'a consent compared with anything but its tick' => [ffRules('any', ['ok', '=', 'yes'])],
]);
