<?php

declare(strict_types=1);

use Bfforms\Builder\Canvas;
use Bfforms\Joomla\ConvertForms\ConvertFormsFormGateway;
use Bfforms\Joomla\ConvertForms\ConvertFormsFormWriter;

require_once __DIR__ . '/../Support/ConvertFormsFakes.php';

/** In-memory Convert Forms: forms as stored params, permissions as flags. */
function fakeConvertForms(array $forms = [], bool $active = true): ConvertFormsFormGateway
{
    return new class ($forms, $active) implements ConvertFormsFormGateway {
        public bool $create = true;
        public bool $edit = true;
        public int $saves = 0;

        public function __construct(public array $forms, public bool $isActive) {}

        public function active(): bool
        {
            return $this->isActive;
        }

        public function get(int $formId): ?array
        {
            return $this->forms[$formId] ?? null;
        }

        public function all(): array
        {
            return array_values(array_map(fn($f) => ['id' => (string) $f['id'], 'title' => $f['title']], $this->forms));
        }

        public function save(int $formId, string $title, array $params): int
        {
            ++$this->saves;
            $id = $formId ?: ($this->forms === [] ? 1 : max(array_keys($this->forms)) + 1);
            // Convert Forms stores JSON: what comes back has been through it.
            $this->forms[$id] = ['id' => $id, 'title' => $title, 'params' => json_decode(json_encode($params), true), 'owner' => $this->forms[$id]['owner'] ?? ''];

            return $id;
        }

        public function claim(int $formId, string $owner): void
        {
            $this->forms[$formId]['owner'] = $owner;
        }

        public function formDefaults(): array
        {
            return ['save_data_to_db' => '1', 'honeypot' => '1'];
        }

        public function fieldDefaults(string $type): array
        {
            return $type === 'submit' ? ['text' => 'Sign up'] : ['size' => 'cf-width-auto', 'required' => '1'];
        }

        public function canCreate(): bool
        {
            return $this->create;
        }

        public function canEdit(): bool
        {
            return $this->edit;
        }

        public function adminUrl(string $query): string
        {
            return '/administrator/index.php?option=com_convertforms&' . $query;
        }
    };
}

function cfwNode(string $kind, array $props = []): stdClass
{
    $node = new stdClass();
    $node->type = Canvas::INPUT;
    $node->props = ['field_kind' => $kind] + $props;

    return $node;
}

/** @return list<array{node: stdClass, page: int}> */
function cfwFields(stdClass ...$nodes): array
{
    return array_map(static fn(stdClass $n): array => ['node' => $n, 'page' => 1], $nodes);
}

it('creates a Convert Forms form from the layout with its own defaults and records the owner', function () {
    $cf = fakeConvertForms();
    $email = cfwNode('email', ['label' => 'Email', 'field_required' => true, 'field_placeholder' => 'you@site']);
    $note = cfwNode('textarea', ['label' => 'Note']);
    $plan = cfwNode('select', ['label' => 'Plan', 'field_choices_text' => "Basic\nPro|pro"]);
    $agree = cfwNode('consent', ['label' => 'I agree', 'field_required' => true]);
    $utm = cfwNode('hidden', ['label' => 'Campaign', 'field_default' => 'spring']);

    $result = (new ConvertFormsFormWriter($cf))->sync('', 'Contact', cfwFields($email, $note, $plan, $agree, $utm), 'key-1');
    $form = $cf->forms[1];
    $f = $form['params']['fields'];

    expect($result)->toMatchArray(['id' => '1', 'unplaced' => [], 'overwritten' => []])
        ->and($form['owner'])->toBe('key-1')
        ->and($form['title'])->toBe('Contact')
        ->and($form['params'])->toMatchArray(['save_data_to_db' => '1', 'honeypot' => '1'])
        ->and($form['params'])->not->toHaveKey('tasks')
        ->and(array_keys($f))->toBe(['fields1', 'fields2', 'fields3', 'fields4', 'fields5', 'fields6'])
        ->and($f['fields1'])->toMatchArray(['key' => '1', 'type' => 'email', 'name' => 'email_1', 'label' => 'Email', 'required' => '1', 'placeholder' => 'you@site', 'size' => 'cf-width-auto'])
        // Explicit: a missing key means required to Convert Forms.
        ->and($f['fields2']['required'])->toBe('0')
        ->and($f['fields3'])->toMatchArray(['type' => 'dropdown', 'name' => 'dropdown_3'])
        ->and($f['fields3']['choices']['choices'])->toBe([1 => ['label' => 'Basic', 'value' => '', 'calc-value' => ''], 2 => ['label' => 'Pro', 'value' => 'pro', 'calc-value' => '']])
        ->and($f['fields4'])->toMatchArray(['type' => 'checkbox', 'label' => 'Consent', 'required' => '1'])
        ->and($f['fields4']['choices']['choices'][1]['label'])->toBe('I agree')
        ->and($f['fields5'])->toMatchArray(['type' => 'hidden', 'value' => 'spring', 'required' => '0'])
        ->and($f['fields6'])->toMatchArray(['type' => 'submit', 'text' => 'Sign up'])
        ->and($email->props['field_id'])->toBe('1')
        ->and($agree->props['label'])->toBe('I agree');
});

it('reads edits made in Convert Forms back and keeps what the builder does not model', function () {
    $cf = fakeConvertForms();
    $company = cfwNode('text', ['label' => 'Company']);
    $topic = cfwNode('radio', ['label' => 'Topic', 'field_choices_text' => "Sales\nSupport"]);
    (new ConvertFormsFormWriter($cf))->sync('', 'Contact', cfwFields($company, $topic), 'key-1');

    $fields = &$cf->forms[1]['params']['fields'];
    $fields['fields1'] = ['name' => 'company', 'label' => 'Company name', 'description' => 'Legal name'] + $fields['fields1'];
    $fields['fields2']['choices']['choices'][1]['calc-value'] = '10';
    $cf->forms[1]['params']['successmsg'] = 'Thanks!';
    unset($fields);

    $writer = new ConvertFormsFormWriter($cf);
    expect($writer->read('1', '1', 'text')['label'])->toBe('Company name')
        ->and($writer->inputName('1', '1'))->toBe('company')
        ->and($writer->inputName('1', '9'))->toBe('9');

    $topic->props['field_choices_text'] = "Support\nSales\nBilling";
    $writer->sync('1', 'Contact', cfwFields($topic, $company), 'key-1');
    $params = $cf->forms[1]['params'];

    expect($company->props['label'])->toBe('Company name')
        // Order follows the layout; the send button stays last.
        ->and(array_keys($params['fields']))->toBe(['fields2', 'fields1', 'fields3'])
        ->and($params['fields']['fields1'])->toMatchArray(['name' => 'company', 'description' => 'Legal name'])
        ->and($params['fields']['fields2']['choices']['choices'][1])->toMatchArray(['label' => 'Sales', 'calc-value' => '10'])
        ->and(array_column($params['fields']['fields2']['choices']['choices'], 'label'))->toBe(['Support', 'Sales', 'Billing'])
        ->and($params['successmsg'])->toBe('Thanks!');
});

it('reports the options both sides changed; the builder wins', function () {
    $cf = fakeConvertForms();
    $name = cfwNode('text', ['label' => 'Name']);
    (new ConvertFormsFormWriter($cf))->sync('', 'C', cfwFields($name), 'k');
    $cf->forms[1]['params']['fields']['fields1']['label'] = 'Plugin label';
    $name->props['label'] = 'Builder label';

    $result = (new ConvertFormsFormWriter($cf))->sync('1', 'C', cfwFields($name), 'k');

    expect($result['overwritten'])->toBe([['field' => 'Builder label', 'option' => 'label', 'plugin' => 'Plugin label', 'builder' => 'Builder label']])
        ->and($cf->forms[1]['params']['fields']['fields1']['label'])->toBe('Builder label');
});

it('tells a one-choice Checkboxes field from a Consent by the element', function () {
    $cf = fakeConvertForms();
    $extras = cfwNode('checkbox', ['label' => 'Extras', 'field_choices_text' => 'Gift wrap']);
    (new ConvertFormsFormWriter($cf))->sync('', 'C', cfwFields($extras), 'k');
    $writer = new ConvertFormsFormWriter($cf);
    $writer->sync('1', 'C', cfwFields($extras), 'k');

    expect($extras->props)->toMatchArray(['label' => 'Extras', 'field_choices_text' => 'Gift wrap'])
        ->and($writer->read('1', '1', 'checkbox'))->toMatchArray(['label' => 'Extras', 'field_choices_text' => 'Gift wrap'])
        ->and($writer->read('1', '1', 'consent'))->toMatchArray(['label' => 'Gift wrap', 'field_choices_text' => '']);
});

it('keeps key and name when the kind changes', function () {
    $cf = fakeConvertForms();
    $node = cfwNode('text', ['label' => 'Phone']);
    (new ConvertFormsFormWriter($cf))->sync('', 'C', cfwFields($node), 'k');
    $node->props['field_kind'] = 'tel';
    (new ConvertFormsFormWriter($cf))->sync('1', 'C', cfwFields($node), 'k');

    expect($cf->forms[1]['params']['fields']['fields1'])->toMatchArray(['key' => '1', 'type' => 'tel', 'name' => 'text_1', 'label' => 'Phone'])
        ->and($cf->forms[1]['params']['fields'])->toHaveCount(2);
});

it('keeps fields with no element, layout fields and plugin fields', function () {
    $cf = fakeConvertForms([7 => ['id' => 7, 'title' => 'Old', 'owner' => 'k', 'params' => ['tasks' => ['x' => 1], 'fields' => [
        'fields3' => ['key' => '3', 'type' => 'heading', 'label' => 'Hello'],
        'fields4' => ['key' => '4', 'type' => 'fileupload', 'name' => 'cv', 'label' => 'CV'],
        'fields5' => ['key' => '5', 'type' => 'text', 'name' => 'extra', 'label' => 'Extra'],
        'fields6' => ['key' => '6', 'type' => 'submit', 'text' => 'Go'],
    ]]]]);
    $native = new stdClass();
    $native->type = Canvas::NATIVE;
    $native->props = ['field_id' => '4'];
    $new = cfwNode('text', ['label' => 'New']);

    $result = (new ConvertFormsFormWriter($cf))->sync('7', 'Old', cfwFields($new, $native), 'k');
    $params = $cf->forms[7]['params'];

    expect(array_keys($params['fields']))->toBe(['fields7', 'fields4', 'fields5', 'fields3', 'fields6'])
        ->and(array_column($result['unplaced'], 'id'))->toBe(['5'])
        ->and($native->props)->toMatchArray(['label' => 'CV', 'plugin_type' => 'fileupload', 'field_required' => true])
        // Never written: the Tasks plugin deletes what is missing from it, and skips when absent.
        ->and($params)->not->toHaveKey('tasks');
});

it('refuses before writing: kinds Convert Forms cannot store, choices left empty, permissions, other owners', function () {
    $cf = fakeConvertForms([3 => ['id' => 3, 'title' => 'X', 'owner' => 'theirs', 'params' => ['fields' => []]]]);
    $writer = new ConvertFormsFormWriter($cf);
    $text = cfwNode('text', ['label' => 'A']);

    expect(fn() => $writer->sync('', 'C', cfwFields(cfwNode('date', ['label' => 'Day']), cfwNode('file', ['label' => 'CV'])), 'k'))->toThrow('cannot be saved in Convert Forms: Day, CV')
        ->and(fn() => $writer->sync('', 'C', cfwFields(cfwNode('radio', ['label' => 'Plan'])), 'k'))->toThrow('at least one choice: Plan')
        ->and(fn() => $writer->sync('3', 'C', cfwFields($text), 'k'))->toThrow('not linked to this layout')
        ->and(fn() => $writer->sync('', 'C', cfwFields($text), ''))->toThrow('no key');
    $cf->create = $cf->edit = false;
    expect(fn() => $writer->sync('', 'C', cfwFields($text), 'k'))->toThrow('not allowed to create')
        ->and(fn() => $writer->sync('3', 'C', cfwFields($text), 'theirs'))->toThrow('not allowed to edit')
        ->and(fn() => $writer->claim('3', 'k'))->toThrow('not allowed to edit')
        ->and($cf->saves)->toBe(0)
        ->and($writer->kinds())->not->toContain('date', 'file', 'name');
});

it('describes a real 5.2.7 form for import, and a first save writes the fields back unchanged', function () {
    $stored = cfForm();
    $fields = [];
    foreach ($stored['fields'] as $f) {
        $fields['fields' . $f['key']] = $f;
    }
    $cf = fakeConvertForms([1 => ['id' => 1, 'title' => 'All types', 'owner' => 'k', 'params' => ['fields' => $fields]]]);
    $writer = new ConvertFormsFormWriter($cf);
    $page = $writer->describe('1')['pages'][0];

    $elements = array_map(Canvas::element(...), $page);
    $writer->sync('1', 'All types', cfwFields(...$elements), 'k');
    $after = $cf->forms[1]['params']['fields'];

    expect(array_column($page, 'type'))->not->toContain('submit', 'heading', 'html', 'divider', 'emptyspace')
        ->and(array_diff(array_keys($fields), array_keys($after)))->toBe([]);
    foreach ($fields as $key => $before) {
        expect(array_diff_key($after[$key], ['required' => 1]))->toEqual(array_diff_key($before, ['required' => 1]));
    }
});
