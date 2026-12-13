<?php

declare(strict_types=1);

use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriters;
use Bfforms\Builder\NoFormWriter;
use Bfforms\WordPress\Cf7\Cf7FormGateway;
use Bfforms\WordPress\Cf7\Cf7FormWriter;
use Bfforms\WordPress\Gf\GfFormWriter;

/** In-memory Contact Form 7: forms as template strings, permissions as flags. */
function fakeCf7(array $forms = [], ?string $version = '6.2.6'): Cf7FormGateway
{
    return new class ($forms, $version) implements Cf7FormGateway {
        public bool $create = true;
        public bool $edit = true;
        /** @var array<int, array<string, mixed>> */
        public array $mails = [];

        public function __construct(public array $forms, private ?string $version) {}

        public function version(): ?string
        {
            return $this->version;
        }

        public function get(int $formId): ?array
        {
            return isset($this->forms[$formId]) ? $this->forms[$formId] + ['mail' => ''] : null;
        }

        public function all(): array
        {
            return array_values(array_map(fn($f) => ['id' => (string) $f['id'], 'title' => $f['title']], $this->forms));
        }

        public function create(string $title, string $form, array $mail, string $owner): int
        {
            $id = ($this->forms === [] ? 0 : max(array_keys($this->forms))) + 1;
            $this->forms[$id] = ['id' => $id, 'title' => $title, 'form' => $form, 'owner' => $owner, 'mail' => implode("\n", $mail)];
            $this->mails[$id] = $mail;

            return $id;
        }

        public function update(int $formId, string $form): void
        {
            $this->forms[$formId]['form'] = $form;
        }

        public function claim(int $formId, string $owner): void
        {
            $this->forms[$formId]['owner'] = $owner;
        }

        public function flamingo(): bool
        {
            return false;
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

/** A Form field element as the builder saves it. */
function cf7Input(string $kind, array $props = []): stdClass
{
    $node = new stdClass();
    $node->type = Canvas::INPUT;
    $node->props = ['field_kind' => $kind] + $props;

    return $node;
}

/** @return list<array{node: stdClass, page: int}> */
function cf7Fields(stdClass ...$nodes): array
{
    return array_map(static fn(stdClass $n): array => ['node' => $n, 'page' => 1], $nodes);
}

it('creates a CF7 form from the layout, with tag names from the labels and a mail listing them', function () {
    $cf7 = fakeCf7();
    $writer = new Cf7FormWriter($cf7);
    $name = cf7Input('text', ['label' => 'Your name', 'field_required' => true, 'field_placeholder' => 'Ana']);
    $email = cf7Input('email', ['label' => 'Your email', 'field_required' => true]);
    $plan = cf7Input('radio', ['label' => 'Plan', 'field_choices_text' => "Basic|basic\nPro|pro"]);
    $agree = cf7Input('consent', ['label' => 'I agree to the terms', 'field_required' => false]);
    $cv = cf7Input('file', ['label' => 'CV', 'field_accept_text' => '.PDF, png', 'field_maxmb' => '2.5']);

    $result = $writer->sync('', 'Contact', cf7Fields($name, $email, $plan, $agree, $cv), 'key-1');

    expect($result['id'])->toBe('1')
        ->and($cf7->forms[1]['owner'])->toBe('key-1')
        ->and($cf7->forms[1]['form'])->toBe(implode("\n\n", [
            "<label> Your name\n    [text* your-name placeholder \"Ana\"] </label>",
            "<label> Your email\n    [email* your-email] </label>",
            "<fieldset>\n    <legend>Plan</legend>\n    [radio plan \"Basic|basic\" \"Pro|pro\"]\n</fieldset>",
            '[acceptance i-agree-to-the-terms optional] I agree to the terms [/acceptance]',
            "<label> CV\n    [file cv filetypes:pdf|png limit:2560kb] </label>",
            '[submit "Submit"]',
        ]))
        ->and($cf7->mails[1]['body'])->toStartWith("Your name: [your-name]\nYour email: [your-email]\nPlan: [plan]")
        ->and($cf7->mails[1]['additional_headers'])->toBe('Reply-To: [your-email]')
        ->and($cf7->mails[1]['attachments'])->toBe('[cv]')
        ->and($name->props['field_id'])->toBe('your-name')
        // Radio buttons are always required in CF7: the element follows.
        ->and($plan->props['field_required'])->toBeTrue()
        ->and($cv->props['field_accept_text'])->toBe('pdf,png')
        ->and($cv->props['field_maxmb'])->toBe('2.5');
});

it('reads core values edited in CF7 back, label included', function () {
    $cf7 = fakeCf7();
    $writer = new Cf7FormWriter($cf7);
    $writer->sync('', 'Contact', cf7Fields(cf7Input('text', ['label' => 'Your name']), cf7Input('select', ['label' => 'Topic', 'field_choices_text' => "Sales\nSupport"])), 'key-1');

    $cf7->forms[1]['form'] = str_replace(
        ["<label> Your name\n    [text your-name]", '[select topic "Sales" "Support"]'],
        ["<label> Full name\n    [text* your-name autocomplete:name placeholder \"Ana Silva\"]", '[select topic "Sales" "Support" "Billing|billing@example.com"]'],
        $cf7->forms[1]['form'],
    );

    expect((new Cf7FormWriter($cf7))->read('1', 'your-name'))->toMatchArray([
        'label' => 'Full name', 'field_required' => true, 'field_placeholder' => 'Ana Silva',
    ])->and((new Cf7FormWriter($cf7))->read('1', 'topic')['field_choices_text'])->toBe("Sales\nSupport\nBilling|billing@example.com");
});

it('keeps options set in CF7, unplaced tags, nameless tags and the submit button on the next save', function () {
    $cf7 = fakeCf7([1 => ['id' => 1, 'title' => 'Contact', 'owner' => 'key-1', 'form' => implode("\n", [
        '<p>Intro text written in CF7</p>',
        '<label> Your name [text* your-name class:big minlength:2 "Default"] </label>',
        '<label> Phone [tel your-phone] </label>',
        '[quiz q-1 "1+1?|2"]',
        '[response]',
        '[submit class:wide "Send it"]',
    ])]]);
    $writer = new Cf7FormWriter($cf7);
    $fields = Canvas::fields(cf7Canvas($writer->describe('1')['pages'][0][0]));

    $result = $writer->sync('1', 'Contact', $fields, 'key-1');

    expect($cf7->forms[1]['form'])->toBe(implode("\n\n", [
        "<label> Your name\n    [text* your-name class:big minlength:2 \"Default\"] </label>",
        "<label> Phone\n    [tel your-phone] </label>",
        '[quiz q-1 "1+1?|2"]',
        '[response]',
        '[submit class:wide "Send it"]',
    ]))
        ->and(array_column($result['unplaced'], 'id'))->toBe(['your-phone', 'q-1'])
        ->and(array_column($result['unplaced'], 'kind'))->toBe(['tel', ''])
        ->and($result['overwritten'])->toBe([]);
});

it('lets the builder win over a CF7 edit of the same option, and says so', function () {
    $cf7 = fakeCf7();
    $writer = new Cf7FormWriter($cf7);
    $node = cf7Input('text', ['label' => 'Your name']);
    $writer->sync('', 'Contact', cf7Fields($node), 'key-1');

    $cf7->forms[1]['form'] = str_replace('[text your-name]', '[text your-name placeholder "From CF7"]', $cf7->forms[1]['form']);
    $node->props['field_placeholder'] = 'From the builder';
    $result = (new Cf7FormWriter($cf7))->sync('1', 'Contact', cf7Fields($node), 'key-1');

    expect($result['overwritten'])->toBe([['field' => 'Your name', 'option' => 'field_placeholder', 'plugin' => 'From CF7', 'builder' => 'From the builder']])
        ->and($cf7->forms[1]['form'])->toContain('[text your-name placeholder "From the builder"]');
});

it('keeps the tag name, class and id when the kind changes in the builder', function () {
    $cf7 = fakeCf7([1 => ['id' => 1, 'title' => 'C', 'owner' => 'key-1', 'form' => '<label> Contact [text* contact class:x id:y minlength:3] </label>']]);
    $node = cf7Input('email', ['label' => 'Contact', 'field_id' => 'contact', 'field_required' => true]);

    (new Cf7FormWriter($cf7))->sync('1', 'C', cf7Fields($node), 'key-1');

    expect($cf7->forms[1]['form'])->toStartWith("<label> Contact\n    [email* contact class:x id:y] </label>");
});

it('refuses to write without the CF7 permission, or into another layout\'s form', function (string $formId, ?string $flag, string $message) {
    $cf7 = fakeCf7([1 => ['id' => 1, 'title' => 'C', 'owner' => 'other', 'form' => '']]);
    if ($flag !== null) {
        $cf7->{$flag} = false;
    }

    expect(fn() => (new Cf7FormWriter($cf7))->sync($formId, 'C', cf7Fields(cf7Input('text', ['label' => 'A'])), 'key-1'))
        ->toThrow(RuntimeException::class, $message);
})->with([
    'create' => ['', 'create', 'not allowed to create'],
    'edit' => ['1', 'edit', 'not allowed to edit'],
    'owner' => ['1', null, 'not linked to this layout'],
]);

it('refuses an inactive or old CF7', function (?string $version, string $kind, string $message) {
    expect(fn() => (new Cf7FormWriter(fakeCf7([], $version)))->sync('', 'C', cf7Fields(cf7Input($kind, ['label' => 'Name'])), 'key-1'))
        ->toThrow(RuntimeException::class, $message);
})->with([
    'inactive' => [null, 'text', 'not active'],
    'old' => ['5.7.7', 'text', '5.8 or later'],
]);

it('scans CF7 tags like CF7 does: content, escaped tags, values after options', function () {
    $tags = Cf7FormWriter::scan('[[text escaped]] [acceptance ok optional] I <b>agree</b> [/acceptance] [select* s multiple include_blank "A" \'B "b"\']');

    expect(array_column($tags, 'name'))->toBe(['ok', 's'])
        ->and($tags[0]['content'])->toBe('I <b>agree</b>')
        ->and($tags[1]['required'])->toBeTrue()
        ->and($tags[1]['options'])->toBe(['multiple', 'include_blank'])
        ->and($tags[1]['values'])->toBe(['A', 'B "b"']);
});

it('posts choice text and stores nothing for CF7-only kinds of logic', function () {
    $writer = new Cf7FormWriter(fakeCf7());

    expect($writer->postsChoiceText())->toBeTrue()
        ->and($writer->logic('1', 'x'))->toBeNull()
        ->and($writer->provider())->toBe('cf7');
});

it('offers CF7 forms for import only to a user who may edit them', function () {
    $cf7 = fakeCf7([1 => ['id' => 1, 'title' => 'C', 'owner' => '', 'form' => '']]);
    $writer = new Cf7FormWriter($cf7);
    expect($writer->forms())->toBe([['id' => '1', 'title' => 'C']]);
    $cf7->create = false;
    expect($writer->forms())->toBe([]);
});

it('binds each Form to one plugin: picked, last synced, Gravity Forms before 0.3.0, else the first active', function () {
    $writers = new FormWriters(new GfFormWriter(fakeGf()), new Cf7FormWriter(fakeCf7()));
    $noGf = new FormWriters(new GfFormWriter(fakeGfInactive()), new Cf7FormWriter(fakeCf7()));

    expect($writers->providerOf(['provider' => 'cf7', 'synced_provider' => 'gf']))->toBe('cf7')
        ->and($writers->providerOf(['synced_provider' => 'cf7', 'form_id' => '3']))->toBe('cf7')
        ->and($writers->providerOf(['form_id' => '3']))->toBe('gf')
        ->and($writers->providerOf([]))->toBe('gf')
        ->and($noGf->providerOf([]))->toBe('cf7')
        // Picking another plugin changes the next save, not the form shown until then.
        ->and($writers->current(['provider' => 'cf7', 'form_id' => '3'])->provider())->toBe('gf')
        ->and($writers->get('wpforms'))->toBeInstanceOf(NoFormWriter::class)
        ->and($writers->options())->toBe(['Gravity Forms' => 'gf', 'Contact Form 7' => 'cf7']);
});

it('unbinds a Form from its plugin form so the next save creates every field in the new plugin', function () {
    $canvas = new stdClass();
    $canvas->type = Canvas::TYPE;
    $canvas->props = ['form_id' => '7', 'sync_unplaced' => [['id' => '9']]];
    $input = cf7Input('text', ['label' => 'A', 'field_id' => '3', Canvas::SNAPSHOT => '{}']);
    $canvas->children = [Canvas::row($input)];

    Canvas::unbind($canvas, Canvas::fields($canvas));

    expect($canvas->props)->toBe(['form_id' => ''])
        ->and($input->props)->toBe(['field_kind' => 'text', 'label' => 'A']);
});

/** A canvas holding one row per described field. */
function cf7Canvas(array ...$fields): stdClass
{
    $canvas = new stdClass();
    $canvas->type = Canvas::TYPE;
    $canvas->props = [];
    $canvas->children = array_map(static fn(array $f): stdClass => Canvas::row(Canvas::element($f)), $fields);

    return $canvas;
}

function fakeGfInactive(): Bfforms\WordPress\Gf\GfFormGateway
{
    return new class implements Bfforms\WordPress\Gf\GfFormGateway {
        public function version(): ?string
        {
            return null;
        }

        public function get(int $formId): ?array
        {
            return null;
        }

        public function all(): array
        {
            return [];
        }

        public function add(array $form): int
        {
            return 0;
        }

        public function update(array $form, int $formId): void {}

        public function canCreate(): bool
        {
            return false;
        }

        public function canEdit(): bool
        {
            return false;
        }
    };
}

it('refers to plugin forms by plugin and id, a bare id being a Gravity Forms form', function () {
    expect(FormWriters::ref('cf7', '5'))->toBe('cf7:5')
        ->and(FormWriters::parseRef('cf7:5'))->toBe(['cf7', '5'])
        ->and(FormWriters::parseRef('5'))->toBe(['gf', '5'])
        ->and(array_map(fn($w) => $w->provider(), (new FormWriters(new GfFormWriter(fakeGfInactive()), new Cf7FormWriter(fakeCf7())))->active()))->toBe(['cf7']);
});

it('writes a Name field as two text tags in a fieldset and reads it back as one field', function () {
    $cf7 = fakeCf7();
    $writer = new Cf7FormWriter($cf7);
    $node = cf7Input('name', ['label' => 'Your name', 'field_required' => true]);

    $writer->sync('', 'C', cf7Fields($node), 'key-1');

    expect($cf7->forms[1]['form'])->toStartWith("<fieldset>\n    <legend>Your name</legend>\n    <label> First\n        [text* your-name-first autocomplete:given-name] </label>\n    <label> Last\n        [text* your-name-last autocomplete:family-name] </label>\n</fieldset>")
        ->and($cf7->mails[1]['body'])->toStartWith('Your name: [your-name-first] [your-name-last]')
        ->and($node->props['field_id'])->toBe('your-name')
        ->and($writer->nameInputs('your-name'))->toBe(['your-name-first', 'your-name-last']);

    $cf7->forms[1]['form'] = str_replace(['<legend>Your name</legend>', '[text* your-name-first', '[text* your-name-last'], ['<legend>Full name</legend>', '[text your-name-first', '[text your-name-last'], $cf7->forms[1]['form']);
    $fresh = new Cf7FormWriter($cf7);
    expect($fresh->read('1', 'your-name'))->toMatchArray(['label' => 'Full name', 'field_required' => false])
        ->and($fresh->describe('1')['pages'][0])->toHaveCount(1)
        ->and($fresh->describe('1')['pages'][0][0])->toMatchArray(['id' => 'your-name', 'kind' => 'name', 'label' => 'Full name']);
});

it('writes a drop-down prompt as CF7\'s first_as_label item and reads it back', function () {
    $cf7 = fakeCf7();
    $writer = new Cf7FormWriter($cf7);
    $node = cf7Input('select', ['label' => 'Topic', 'field_placeholder' => 'Pick one', 'field_choices_text' => "Sales\nSupport"]);

    $writer->sync('', 'C', cf7Fields($node), 'key-1');

    expect($cf7->forms[1]['form'])->toContain('[select topic first_as_label "Pick one" "Sales" "Support"]')
        ->and($node->props['field_placeholder'])->toBe('Pick one')
        ->and($node->props['field_choices_text'])->toBe("Sales\nSupport")
        ->and((new Cf7FormWriter($cf7))->describe('1')['pages'][0][0]['kind'])->toBe('select');
});

it('warns about fields the CF7 mail leaves out, never at creation', function () {
    $cf7 = fakeCf7();
    $writer = new Cf7FormWriter($cf7);
    $email = cf7Input('email', ['label' => 'Email']);
    $result = $writer->sync('', 'C', cf7Fields($email), 'key-1');
    expect($result['notices'])->toBe([]);

    $phone = cf7Input('tel', ['label' => 'Phone']);
    $name = cf7Input('name', ['label' => 'Name']);
    $result = (new Cf7FormWriter($cf7))->sync('1', 'C', cf7Fields($email, $phone, $name), 'key-1');

    expect($result['notices'])->toHaveCount(1)
        ->and($result['notices'][0])->toStartWith('Not in the Contact Form 7 mail: Phone, Name.');
});

it('leaves a form with every kind unchanged on a save without edits', function () {
    $cf7 = fakeCf7();
    $writer = new Cf7FormWriter($cf7);
    $nodes = [
        cf7Input('text', ['label' => 'Text', 'field_required' => true, 'field_placeholder' => 'T']),
        cf7Input('email', ['label' => 'Email', 'field_required' => true]),
        cf7Input('tel', ['label' => 'Phone']),
        cf7Input('url', ['label' => 'Site', 'field_placeholder' => 'https://']),
        cf7Input('textarea', ['label' => 'Message', 'field_placeholder' => 'Say "hi" [here]']),
        cf7Input('number', ['label' => 'Age', 'field_required' => true]),
        cf7Input('select', ['label' => 'Topic', 'field_placeholder' => 'Pick', 'field_choices_text' => "A|a\nB|b"]),
        cf7Input('radio', ['label' => 'Plan', 'field_choices_text' => "Basic\nPro"]),
        cf7Input('checkbox', ['label' => 'Extras', 'field_required' => true, 'field_choices_text' => "X\nY"]),
        cf7Input('consent', ['label' => 'I agree', 'field_required' => true]),
        cf7Input('date', ['label' => 'When']),
        cf7Input('hidden', ['label' => 'Source', 'field_default' => 'landing']),
        cf7Input('file', ['label' => 'CV', 'field_accept_text' => 'pdf', 'field_maxmb' => '2']),
        cf7Input('name', ['label' => 'Name', 'field_required' => true]),
    ];
    $writer->sync('', 'All', cf7Fields(...$nodes), 'key-1');
    $first = $cf7->forms[1]['form'];
    $props = array_map(static fn(stdClass $n): array => $n->props, $nodes);

    $fresh = new Cf7FormWriter($cf7);
    $result = $fresh->sync('1', 'All', cf7Fields(...$nodes), 'key-1');

    expect($cf7->forms[1]['form'])->toBe($first)
        ->and($result['overwritten'])->toBe([])
        ->and($result['unplaced'])->toBe([])
        ->and(array_map(static fn(stdClass $n): array => $n->props, $nodes))->toBe($props);
    foreach ($nodes as $n) {
        $read = $fresh->read('1', $n->props['field_id']);
        expect($read)->not->toBeNull();
        foreach ($read as $key => $value) {
            expect($n->props[$key])->toBe($value);
        }
    }
});
