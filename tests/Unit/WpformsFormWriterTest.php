<?php

declare(strict_types=1);

use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriters;
use Bfforms\WordPress\Wpforms\WpformsFormGateway;
use Bfforms\WordPress\Wpforms\WpformsFormWriter;

/** In-memory WPForms: forms as WPForms' form data arrays, permissions and Pro as flags. */
function fakeWpformsWriter(array $forms = [], bool $pro = true): WpformsFormGateway
{
    return new class ($forms, $pro) implements WpformsFormGateway {
        public bool $create = true;
        public bool $edit = true;
        public int $updates = 0;

        public function __construct(public array $forms, public bool $isPro) {}

        public function version(): ?string
        {
            return '2.0.5.3';
        }

        public function pro(): bool
        {
            return $this->isPro;
        }

        public function get(int $formId): ?array
        {
            return $this->forms[$formId] ?? null;
        }

        public function all(): array
        {
            return array_values(array_map(fn($f) => ['id' => (string) $f['id'], 'title' => $f['title']], $this->forms));
        }

        public function create(string $title, string $owner): int
        {
            $id = ($this->forms === [] ? 100 : max(array_keys($this->forms))) + 1;
            $this->forms[$id] = ['id' => $id, 'title' => $title, 'owner' => $owner, 'data' => [
                'id' => $id, 'field_id' => '0',
                'settings' => ['form_title' => $title, 'notification_enable' => '1', 'notifications' => ['1' => ['message' => '{all_fields}']]],
            ]];

            return $id;
        }

        public function update(int $formId, array $data): void
        {
            ++$this->updates;
            $this->forms[$formId]['data'] = $data;
        }

        public function claim(int $formId, string $owner): void
        {
            $this->forms[$formId]['owner'] = $owner;
        }

        public function canCreate(): bool
        {
            return $this->create;
        }

        public function canEdit(int $formId): bool
        {
            return $this->edit;
        }
    };
}

function wpfwInput(string $kind, array $props = []): stdClass
{
    $node = new stdClass();
    $node->type = Canvas::INPUT;
    $node->props = ['field_kind' => $kind] + $props;

    return $node;
}

/** @return list<array{node: stdClass, page: int}> */
function wpfwFields(array ...$pairs): array
{
    return array_map(static fn(array $p): array => ['node' => $p[0], 'page' => $p[1] ?? 1], $pairs);
}

it('creates a WPForms form from the layout, keeping WPForms defaults and the owner', function () {
    $wpf = fakeWpformsWriter();
    $writer = new WpformsFormWriter($wpf);
    $name = wpfwInput('name', ['label' => 'Your name', 'field_required' => true]);
    $email = wpfwInput('email', ['label' => 'Email', 'field_required' => true, 'field_placeholder' => 'you@site']);
    $plan = wpfwInput('radio', ['label' => 'Plan', 'field_choices_text' => "Basic\nPro|pro"]);
    $agree = wpfwInput('consent', ['label' => 'I agree', 'field_required' => true]);
    $cv = wpfwInput('file', ['label' => 'CV', 'field_accept_text' => '.PDF, png', 'field_maxmb' => '2', 'field_multiple' => true, 'field_maxfiles' => '3']);

    $result = $writer->sync('', 'Contact', wpfwFields([$name], [$email], [$plan], [$agree], [$cv]), 'key-1');
    $form = $wpf->forms[101];
    $f = $form['data']['fields'];

    expect($result['id'])->toBe('101')
        ->and($form['owner'])->toBe('key-1')
        ->and(array_keys($f))->toBe([1, 2, 3, 4, 5])
        ->and($form['data']['field_id'])->toBe('6')
        // WPForms' default notification, set at creation, survives the sync.
        ->and($form['data']['settings']['notifications']['1']['message'])->toBe('{all_fields}')
        ->and($f['1'])->toMatchArray(['type' => 'name', 'format' => 'first-last', 'required' => '1', 'label' => 'Your name'])
        ->and($f['2'])->toMatchArray(['type' => 'email', 'placeholder' => 'you@site', 'required' => '1'])
        ->and($f['3']['choices'])->toBe([
            1 => ['label' => 'Basic', 'value' => '', 'image' => '', 'icon' => '', 'icon_style' => ''],
            2 => ['label' => 'Pro', 'value' => 'pro', 'image' => '', 'icon' => '', 'icon_style' => ''],
        ])
        ->and($f['3'])->not->toHaveKey('required')
        ->and($f['4'])->toMatchArray(['type' => 'gdpr-checkbox', 'label' => 'GDPR Agreement'])
        ->and($f['4']['choices'][1]['label'])->toBe('I agree')
        ->and($f['5'])->toMatchArray(['type' => 'file-upload', 'extensions' => 'pdf,png', 'max_size' => '2', 'style' => 'modern', 'max_file_number' => '3'])
        ->and($name->props['field_id'])->toBe('1')
        ->and($cv->props['field_accept_text'])->toBe('pdf,png')
        ->and($writer->nameInputs('1'))->toBe(['1.first', '1.last'])
        ->and($writer->postsChoiceText())->toBeTrue();
});

it('reads edits made in WPForms back and keeps the keys the builder does not model', function () {
    $wpf = fakeWpformsWriter();
    (new WpformsFormWriter($wpf))->sync('', 'Contact', wpfwFields([wpfwInput('text', ['label' => 'Company'])], [wpfwInput('select', ['label' => 'Topic', 'field_choices_text' => "Sales\nSupport"])]), 'key-1');

    $wpf->forms[101]['data']['fields']['1'] = ['label' => 'Company name', 'required' => '1', 'placeholder' => 'ACME', 'css' => 'big', 'limit_enabled' => '1', 'limit_count' => '40'] + $wpf->forms[101]['data']['fields']['1'];
    $wpf->forms[101]['data']['fields']['2']['choices'][3] = ['label' => 'Billing', 'value' => '', 'default' => '1'];

    $writer = new WpformsFormWriter($wpf);
    expect($writer->read('101', '1'))->toMatchArray(['label' => 'Company name', 'field_required' => true, 'field_placeholder' => 'ACME'])
        ->and($writer->read('101', '2')['field_choices_text'])->toBe("Sales\nSupport\nBilling");

    // A save from an element that still holds the old snapshot keeps the WPForms edits.
    $company = wpfwInput('text', ['label' => 'Company', 'field_id' => '1', Canvas::SNAPSHOT => Canvas::encodeSnapshot(['label' => 'Company', 'field_required' => false, 'field_placeholder' => '', 'field_choices_text' => '', 'field_default' => '', 'field_accept_text' => '', 'field_maxmb' => '', 'field_multiple' => false, 'field_maxfiles' => ''])]);
    $writer->sync('101', 'Contact', wpfwFields([$company]), 'key-1');
    $f = $wpf->forms[101]['data']['fields'];

    expect($f['1'])->toMatchArray(['label' => 'Company name', 'required' => '1', 'css' => 'big', 'limit_count' => '40'])
        ->and($company->props['label'])->toBe('Company name')
        // Topic has no element now: kept, and listed as unplaced.
        ->and($f)->toHaveKey('2')
        ->and($f['2']['choices'][3]['default'])->toBe('1');
});

it('keeps choice keys and their settings when choices are edited in the builder', function () {
    $wpf = fakeWpformsWriter([7 => ['id' => 7, 'title' => 'T', 'owner' => 'k', 'data' => ['field_id' => '3', 'fields' => [
        '2' => ['id' => '2', 'type' => 'radio', 'label' => 'Plan', 'choices' => [
            1 => ['label' => 'Basic', 'value' => '', 'image' => 'b.png'],
            5 => ['label' => 'Pro', 'value' => '', 'default' => '1'],
        ]],
    ]]]]);
    $plan = wpfwInput('radio', ['label' => 'Plan', 'field_id' => '2', 'field_choices_text' => "Pro\nTeam\nBasic"]);

    (new WpformsFormWriter($wpf))->sync('7', 'T', wpfwFields([$plan]), 'k');

    expect($wpf->forms[7]['data']['fields']['2']['choices'])->toBe([
        5 => ['label' => 'Pro', 'value' => '', 'default' => '1'],
        6 => ['label' => 'Team', 'value' => '', 'image' => '', 'icon' => '', 'icon_style' => ''],
        1 => ['label' => 'Basic', 'value' => '', 'image' => 'b.png'],
    ]);
});

it('writes page breaks between pages and the closing one WPForms expects', function () {
    $wpf = fakeWpformsWriter();
    $writer = new WpformsFormWriter($wpf);
    $writer->sync('', 'Steps', wpfwFields([wpfwInput('text', ['label' => 'A'])], [wpfwInput('text', ['label' => 'B']), 2], [wpfwInput('text', ['label' => 'C']), 3]), 'key-1');
    $f = array_values($wpf->forms[101]['data']['fields']);

    expect(array_map(fn($x) => $x['type'] . ':' . ($x['position'] ?? ''), $f))->toBe(['text:', 'pagebreak:', 'text:', 'pagebreak:', 'text:', 'pagebreak:bottom'])
        ->and(array_map(fn($p) => array_column($p, 'label'), $writer->describe('101')['pages']))->toBe([['A'], ['B'], ['C']]);

    // Back to one page: the breaks go.
    $a = wpfwInput('text', ['label' => 'A', 'field_id' => '1']);
    $writer->sync('101', 'Steps', wpfwFields([$a]), 'key-1');
    expect(array_column(array_values($wpf->forms[101]['data']['fields']), 'type'))->toBe(['text', 'text', 'text']);
});

it('offers in the builder only what the installed WPForms can store', function () {
    $lite = new WpformsFormWriter(fakeWpformsWriter([], false));
    $pro = new WpformsFormWriter(fakeWpformsWriter());

    expect((new FormWriters($lite))->kinds())->toBe(['text', 'email', 'textarea', 'number', 'select', 'radio', 'checkbox', 'consent', 'name'])
        ->and((new FormWriters($lite))->pages())->toBeFalse()
        ->and((new FormWriters($pro))->kinds())->toBe(array_values(Canvas::KINDS))
        ->and((new FormWriters($pro))->pages())->toBeTrue()
        // No active plugin: nothing is hidden, the site may get one later.
        ->and((new FormWriters())->pages())->toBeTrue();
});

it('refuses on WPForms Lite a save that needs Pro, before writing', function () {
    $wpf = fakeWpformsWriter(pro: false);
    $writer = new WpformsFormWriter($wpf);

    expect(fn() => $writer->sync('', 'Contact', wpfwFields([wpfwInput('text', ['label' => 'Name'])], [wpfwInput('tel', ['label' => 'Phone'])], [wpfwInput('text', ['label' => 'Later']), 2]), 'key-1'))
        ->toThrow(RuntimeException::class, 'these fields need WPForms Pro: Phone, Page break')
        ->and($wpf->forms)->toBe([]);

    $writer->sync('', 'Contact', wpfwFields([wpfwInput('text', ['label' => 'Name'])], [wpfwInput('consent', ['label' => 'OK'])]), 'key-1');
    expect($wpf->forms)->toHaveKey(101)
        ->and($writer->entriesUrl('101'))->toBe('');
});

it('refuses to write a form another layout owns, or without WPForms permissions', function () {
    $wpf = fakeWpformsWriter([7 => ['id' => 7, 'title' => 'T', 'owner' => 'other', 'data' => ['fields' => []]]]);

    expect(fn() => (new WpformsFormWriter($wpf))->sync('7', 'T', wpfwFields([wpfwInput('text', ['label' => 'A'])]), 'mine'))
        ->toThrow(RuntimeException::class, 'not linked to this layout');

    $wpf->create = false;
    expect(fn() => (new WpformsFormWriter($wpf))->sync('', 'T', wpfwFields([wpfwInput('text', ['label' => 'A'])]), 'mine'))
        ->toThrow(RuntimeException::class, 'not allowed to create');
    expect($wpf->updates)->toBe(0);
});

it('converts a field in place when its kind changes, keeping its id and generic keys', function () {
    $wpf = fakeWpformsWriter([7 => ['id' => 7, 'title' => 'T', 'owner' => 'k', 'data' => ['field_id' => '4', 'fields' => [
        '3' => ['id' => '3', 'type' => 'text', 'label' => 'Phone', 'css' => 'wide', 'limit_enabled' => '1', 'conditional_logic' => '1', 'conditionals' => [[['field' => '1', 'operator' => '==', 'value' => 'x']]]],
    ]]]]);
    $phone = wpfwInput('tel', ['label' => 'Phone', 'field_id' => '3']);

    (new WpformsFormWriter($wpf))->sync('7', 'T', wpfwFields([$phone]), 'k');
    $f = $wpf->forms[7]['data']['fields']['3'];

    expect($f)->toMatchArray(['id' => '3', 'type' => 'phone', 'format' => 'smart', 'css' => 'wide', 'conditional_logic' => '1'])
        ->and($f)->not->toHaveKey('limit_enabled')
        ->and($phone->props['field_id'])->toBe('3');
});

it('turns expressible WPForms logic into the browser rule, choice keys as labels', function () {
    $data = ['fields' => [
        '1' => ['id' => '1', 'type' => 'radio', 'label' => 'Plan', 'choices' => [1 => ['label' => 'Basic'], 2 => ['label' => 'Pro']]],
        '2' => ['id' => '2', 'type' => 'text', 'label' => 'Company'],
    ]];
    $all = ['conditional_logic' => '1', 'conditional_type' => 'show', 'conditionals' => [[['field' => '1', 'operator' => '==', 'value' => '2'], ['field' => '2', 'operator' => 'c', 'value' => 'Inc']]]];
    $any = ['conditional_logic' => '1', 'conditional_type' => 'hide', 'conditionals' => [[['field' => '1', 'operator' => '!=', 'value' => '1']], [['field' => '2', 'operator' => '^', 'value' => 'A']]]];
    $mixed = ['conditional_logic' => '1', 'conditionals' => [[['field' => '1', 'operator' => '==', 'value' => '1'], ['field' => '2', 'operator' => '==', 'value' => 'x']], [['field' => '2', 'operator' => '==', 'value' => 'y']]]];
    $empty = ['conditional_logic' => '1', 'conditionals' => [[['field' => '2', 'operator' => 'e', 'value' => '']]]];

    expect(WpformsFormWriter::logicOf($all, $data))->toBe(['action' => 'show', 'match' => 'all', 'rules' => [
        ['field' => '1', 'op' => 'is', 'value' => 'Pro'], ['field' => '2', 'op' => 'contains', 'value' => 'Inc'],
    ]])
        ->and(WpformsFormWriter::logicOf($any, $data))->toBe(['action' => 'hide', 'match' => 'any', 'rules' => [
            ['field' => '1', 'op' => 'isnot', 'value' => 'Basic'], ['field' => '2', 'op' => 'starts_with', 'value' => 'A'],
        ]])
        ->and(WpformsFormWriter::logicOf($mixed, $data))->toBeNull()
        ->and(WpformsFormWriter::logicOf($empty, $data))->toBeNull()
        ->and(WpformsFormWriter::logicOf(['conditional_logic' => '0'] + $all, $data))->toBeNull();
});

it('describes a WPForms form by page, with fields it does not model as Plugin fields', function () {
    $wpf = fakeWpformsWriter([7 => ['id' => 7, 'title' => 'Survey', 'owner' => '', 'data' => ['fields' => [
        '0' => ['id' => '0', 'type' => 'pagebreak', 'position' => 'top', 'indicator' => 'progress'],
        '1' => ['id' => '1', 'type' => 'name', 'format' => 'simple', 'label' => 'Name'],
        '2' => ['id' => '2', 'type' => 'email', 'label' => 'Email', 'required' => '1'],
        '3' => ['id' => '3', 'type' => 'pagebreak', 'title' => 'More'],
        '4' => ['id' => '4', 'type' => 'radio', 'label' => 'Size', 'show_values' => '1', 'choices' => [1 => ['label' => 'S', 'value' => 's']]],
        '5' => ['id' => '5', 'type' => 'date-time', 'label' => 'When', 'format' => 'date-time'],
        '6' => ['id' => '6', 'type' => 'html', 'label' => 'Note'],
        '7' => ['id' => '7', 'type' => 'pagebreak', 'position' => 'bottom'],
    ]]]]);

    $pages = (new WpformsFormWriter($wpf))->describe('7')['pages'];

    expect(array_map(fn($p) => array_map(fn($f) => $f['id'] . '=' . $f['kind'], $p), $pages))->toBe([['1=text', '2=email'], ['4=', '5=', '6=']])
        ->and($pages[0][1]['required'])->toBeTrue();
});

it('moves a Plugin field with its element and claims a form on import', function () {
    $wpf = fakeWpformsWriter([7 => ['id' => 7, 'title' => 'T', 'owner' => '', 'data' => ['field_id' => '9', 'fields' => [
        '6' => ['id' => '6', 'type' => 'html', 'label' => 'Note', 'code' => '<b>hi</b>'],
        '8' => ['id' => '8', 'type' => 'text', 'label' => 'A'],
    ]]]]);
    $writer = new WpformsFormWriter($wpf);
    $writer->claim('7', 'k');

    $native = new stdClass();
    $native->type = Canvas::NATIVE;
    $native->props = ['field_id' => '6'];
    $writer->sync('7', 'T', wpfwFields([wpfwInput('text', ['label' => 'A', 'field_id' => '8'])], [$native]), 'k');

    expect($wpf->forms[7]['owner'])->toBe('k')
        ->and(array_keys($wpf->forms[7]['data']['fields']))->toBe([8, 6])
        ->and($wpf->forms[7]['data']['fields']['6']['code'])->toBe('<b>hi</b>')
        ->and($native->props['plugin_type'])->toBe('html');
});

it('models a simple-format Name as a text input without changing its WPForms type', function () {
    $wpf = fakeWpformsWriter([7 => ['id' => 7, 'title' => 'T', 'owner' => 'k', 'data' => ['field_id' => '2', 'fields' => [
        '1' => ['id' => '1', 'type' => 'name', 'format' => 'simple', 'label' => 'Name', 'required' => '1', 'simple_placeholder' => 'Jane', 'css' => 'x'],
    ]]]]);
    $writer = new WpformsFormWriter($wpf);

    expect($writer->read('7', '1'))->toMatchArray(['label' => 'Name', 'field_required' => true, 'field_placeholder' => 'Jane']);

    $name = wpfwInput('text', ['label' => 'Full name', 'field_id' => '1', 'field_required' => true, 'field_placeholder' => 'Your name']);
    $writer->sync('7', 'T', wpfwFields([$name]), 'k');
    $f = $wpf->forms[7]['data']['fields']['1'];

    expect($f)->toMatchArray(['type' => 'name', 'format' => 'simple', 'label' => 'Full name', 'required' => '1', 'simple_placeholder' => 'Your name', 'css' => 'x'])
        ->and($f)->not->toHaveKey('placeholder')
        ->and($writer->describe('7')['pages'][0][0]['kind'])->toBe('text');
});
