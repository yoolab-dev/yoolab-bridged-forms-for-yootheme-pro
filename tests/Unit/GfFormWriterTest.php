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

use Bfforms\Builder\Canvas;
use Bfforms\WordPress\Gf\GfFormGateway;

/** In-memory Gravity Forms: forms as arrays, permissions as flags. */
function fakeGf(array $forms = []): GfFormGateway
{
    return new class ($forms) implements GfFormGateway {
        public bool $create = true;
        public bool $edit = true;
        public int $writes = 0;

        public function __construct(public array $forms) {}

        public function version(): ?string
        {
            return '3.0.2';
        }

        public function get(int $formId): ?array
        {
            return $this->forms[$formId] ?? null;
        }

        public function all(): array
        {
            return array_values(array_map(fn($f) => ['id' => (string) $f['id'], 'title' => (string) $f['title']], $this->forms));
        }

        public function add(array $form): int
        {
            $id = ($this->forms === [] ? 0 : max(array_keys($this->forms))) + 1;
            $this->forms[$id] = ['id' => $id] + $form;
            ++$this->writes;

            return $id;
        }

        public function update(array $form, int $formId): void
        {
            $this->forms[$formId] = $form;
            ++$this->writes;
        }

        public function canCreate(): bool
        {
            return $this->create;
        }

        public function canEdit(): bool
        {
            return $this->edit;
        }
    };
}

/** A canvas laid out like an import of $writer->describe($formId). */
function importedCanvas(GfFormWriter $writer, string $formId): stdClass
{
    $canvas = new stdClass();
    $canvas->type = Canvas::TYPE;
    $canvas->props = [];
    $canvas->children = [];
    foreach ($writer->describe($formId)['pages'] as $i => $fields) {
        if ($i > 0) {
            $break = new stdClass();
            $break->type = Canvas::BREAK;
            $break->props = [];
            $canvas->children[] = Canvas::row($break);
        }
        foreach ($fields as $field) {
            $canvas->children[] = Canvas::row(Canvas::element($field));
        }
    }

    return $canvas;
}

/** A GF form with settings the builder does not model, as GF stores them. */
function richGfForm(): array
{
    return ['id' => 1, 'title' => 'Rich', 'bfforms' => ['owner' => 'key-1'],
        'pagination' => ['type' => 'percentage', 'pages' => ['About you', 'Details'], 'style' => 'blue', 'display_progressbar_on_confirmation' => true],
        'lastPageButton' => ['type' => 'text', 'text' => 'Go back'],
        'fields' => [
            ['type' => 'name', 'id' => 1, 'label' => 'Name', 'isRequired' => true, 'pageNumber' => 1, 'nameFormat' => 'advanced', 'inputs' => [
                ['id' => '1.2', 'label' => 'Title', 'name' => '', 'isHidden' => true],
                ['id' => '1.3', 'label' => 'Given name', 'name' => '', 'customLabel' => 'Your given name'],
                ['id' => '1.4', 'label' => 'Middle', 'name' => ''],
                ['id' => '1.6', 'label' => 'Family name', 'name' => ''],
                ['id' => '1.8', 'label' => 'Suffix', 'name' => '', 'isHidden' => true],
            ]],
            ['type' => 'date', 'id' => 2, 'label' => 'Start', 'isRequired' => false, 'pageNumber' => 1, 'placeholder' => '', 'dateType' => 'datepicker', 'dateFormat' => 'dmy', 'calendarIconType' => 'calendar'],
            ['type' => 'select', 'id' => 3, 'label' => 'Plan', 'isRequired' => false, 'pageNumber' => 1, 'placeholder' => '', 'enableChoiceValue' => true, 'choices' => [
                ['text' => 'Basic', 'value' => 'basic', 'isSelected' => true, 'price' => '1.00'],
                ['text' => 'Pro', 'value' => 'pro', 'isSelected' => false, 'price' => '9.00'],
            ]],
            ['type' => 'page', 'id' => 4, 'pageNumber' => 2, 'label' => '', 'nextButton' => ['type' => 'text', 'text' => 'Continue'], 'previousButton' => ['type' => 'image', 'imageUrl' => 'back.png'],
                'conditionalLogic' => ['actionType' => 'show', 'logicType' => 'all', 'rules' => [['fieldId' => '3', 'operator' => 'is', 'value' => 'pro']]]],
            ['type' => 'fileupload', 'id' => 5, 'label' => 'CV', 'isRequired' => false, 'pageNumber' => 2, 'allowedExtensions' => 'pdf, PNG', 'maxFileSize' => '', 'multipleFiles' => false, 'maxFiles' => ''],
            ['type' => 'consent', 'id' => 6, 'label' => 'Consent', 'checkboxLabel' => 'I agree', 'isRequired' => true, 'pageNumber' => 2, 'inputs' => [
                ['id' => '6.1', 'label' => 'Agreed', 'name' => ''],
                ['id' => '6.2', 'label' => 'Text', 'name' => '', 'isHidden' => true],
                ['id' => '6.3', 'label' => 'Description', 'name' => '', 'isHidden' => true],
            ]],
            ['type' => 'list', 'id' => 7, 'label' => 'Refs', 'isRequired' => false, 'pageNumber' => 2],
        ]];
}

it('leaves a Gravity Forms form identical after import and a save without edits', function () {
    $gf = fakeGf([1 => richGfForm()]);
    $writer = new GfFormWriter($gf);

    $result = $writer->sync('1', 'Rich', Canvas::fields(importedCanvas($writer, '1')), 'key-1');

    expect($gf->forms[1])->toBe(richGfForm())
        ->and($result['unplaced'])->toBe([])
        ->and($result['overwritten'])->toBe([]);
});

it('refuses to write without the Gravity Forms permission', function (string $formId, string $flag, string $message) {
    $gf = fakeGf([1 => richGfForm()]);
    $gf->{$flag} = false;
    $writer = new GfFormWriter($gf);

    expect(fn() => $writer->sync($formId, 'Rich', [], 'key-1'))->toThrow(RuntimeException::class, $message)
        ->and($gf->writes)->toBe(0);
})->with([
    'edit an existing form' => ['1', 'edit', 'not allowed to edit'],
    'create a new form' => ['', 'create', 'not allowed to create'],
]);

it('offers forms for import only to a user who may edit Gravity Forms forms', function () {
    $gf = fakeGf([1 => richGfForm()]);
    $writer = new GfFormWriter($gf);
    expect($writer->forms())->not->toBe([]);

    $gf->edit = false;
    expect($writer->forms())->toBe([]);
});

it('refuses a form that belongs to another layout, or to none', function (array $meta) {
    $form = ['bfforms' => $meta] + richGfForm();
    if ($meta === []) {
        unset($form['bfforms']);
    }
    $gf = fakeGf([1 => $form]);

    expect(fn() => (new GfFormWriter($gf))->sync('1', 'Rich', [], 'key-1'))->toThrow(RuntimeException::class, 'not linked to this layout')
        ->and($gf->writes)->toBe(0);
})->with([
    'another owner' => [['owner' => 'key-2']],
    'no owner' => [[]],
]);

it('creates a new form owned by the layout, and lets import claim an existing one', function () {
    $gf = fakeGf();
    $writer = new GfFormWriter($gf);
    $field = (object) ['type' => Canvas::INPUT, 'props' => ['field_kind' => 'email', 'label' => 'Email', 'field_required' => true]];

    $result = $writer->sync('', 'New', [['node' => $field, 'page' => 1]], 'key-9');
    $form = $gf->forms[(int) $result['id']];

    expect($form['bfforms']['owner'])->toBe('key-9')
        ->and($form['fields'][0]['type'])->toBe('email')
        ->and($field->props['field_id'])->toBe('1');

    $gf->forms[5] = ['id' => 5, 'title' => 'Legacy', 'fields' => []];
    $writer->claim('5', 'key-5');
    expect($gf->forms[5]['bfforms']['owner'])->toBe('key-5');
});

it('keeps an existing name field\'s inputs, making First and Last visible', function () {
    $form = richGfForm();
    $form['fields'][0]['inputs'][1]['isHidden'] = true;
    $gf = fakeGf([1 => $form]);
    $writer = new GfFormWriter($gf);

    $writer->sync('1', 'Rich', Canvas::fields(importedCanvas($writer, '1')), 'key-1');
    $inputs = $gf->forms[1]['fields'][0]['inputs'];

    expect($inputs[1])->toBe(['id' => '1.3', 'label' => 'Given name', 'name' => '', 'customLabel' => 'Your given name'])
        ->and($inputs[2]['label'])->toBe('Middle');
});

it('imports a dropdown date as a Plugin field', function () {
    $form = richGfForm();
    $form['fields'][1]['dateType'] = 'datedropdown';

    $pages = (new GfFormWriter(fakeGf([1 => $form])))->describe('1')['pages'];

    expect($pages[0][1]['kind'])->toBe('');
});

it('converts a field in place when its kind changes in the builder', function () {
    $form = richGfForm();
    $form['fields'][2]['adminLabel'] = 'plan';
    $form['fields'][2]['conditionalLogic'] = ['actionType' => 'show', 'logicType' => 'all', 'rules' => [['fieldId' => '2', 'operator' => 'is', 'value' => 'x']]];
    $gf = fakeGf([1 => $form]);
    $writer = new GfFormWriter($gf);
    $fields = Canvas::fields(importedCanvas($writer, '1'));
    $plan = array_values(array_filter($fields, fn($f) => ($f['node']->props['field_id'] ?? '') === '3'))[0]['node'];
    $plan->props['field_kind'] = 'radio';

    $result = $writer->sync('1', 'Rich', $fields, 'key-1');
    $byId = array_column($gf->forms[1]['fields'], null, 'id');

    expect(count($gf->forms[1]['fields']))->toBe(count($form['fields']))
        ->and($byId[3]['type'])->toBe('radio')
        ->and($byId[3]['adminLabel'])->toBe('plan')
        ->and($byId[3]['conditionalLogic'])->toBe($form['fields'][2]['conditionalLogic'])
        ->and($byId[3])->not->toHaveKey('placeholder')
        ->and($plan->props['field_id'])->toBe('3')
        ->and($result['unplaced'] ?? [])->toBe([]);
});

it('keeps checkbox input ids of unchanged choices when the choices change', function () {
    $form = ['id' => 1, 'title' => 'Boxes', 'bfforms' => ['owner' => 'key-1'], 'fields' => [
        ['type' => 'checkbox', 'id' => 4, 'label' => 'Topics', 'isRequired' => false, 'pageNumber' => 1,
            'choices' => [['text' => 'Design', 'value' => 'Design'], ['text' => 'Code', 'value' => 'Code'], ['text' => 'Ops', 'value' => 'Ops']],
            'inputs' => [['id' => '4.1', 'label' => 'Design', 'name' => ''], ['id' => '4.2', 'label' => 'Code', 'name' => ''], ['id' => '4.3', 'label' => 'Ops', 'name' => '']]],
    ]];
    $gf = fakeGf([1 => $form]);
    $writer = new GfFormWriter($gf);
    $fields = Canvas::fields(importedCanvas($writer, '1'));
    // Design removed, Writing added first, Code and Ops kept (reordered).
    $fields[0]['node']->props['field_choices_text'] = "Writing\nOps\nCode";

    $writer->sync('1', 'Boxes', $fields, 'key-1');

    expect(array_column($gf->forms[1]['fields'][0]['inputs'], 'id', 'label'))->toBe(['Writing' => '4.4', 'Ops' => '4.3', 'Code' => '4.2']);
});
