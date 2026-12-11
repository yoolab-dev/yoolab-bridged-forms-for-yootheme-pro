<?php

declare(strict_types=1);

use Bfforms\Adapter\FormNotFound;
use Bfforms\Schema\Field;
use Bfforms\Submit\UploadedFile;
use Bfforms\WordPress\Cf7\Cf7Adapter;

require_once __DIR__ . '/../Support/Cf7Fakes.php';

it('lists forms with their ids and titles', function () {
    $adapter = new Cf7Adapter(cf7source(['12' => contactForm(), '7' => ['title' => '', 'tags' => []]]));

    expect(array_map(fn($r) => $r->toArray(), $adapter->listForms()))->toBe([
        ['id' => '12', 'title' => 'Contact'],
        ['id' => '7', 'title' => '#7'],
    ]);
});

it('reports availability from the source', function () {
    expect((new Cf7Adapter(cf7source([], active: false)))->available())->toBeFalse()
        ->and((new Cf7Adapter(cf7source([])))->available())->toBeTrue();
});

it('maps every core field type in form order and skips the submit button', function () {
    $schema = (new Cf7Adapter(cf7source(['12' => contactForm()])))->getSchema('12');

    expect(array_map(fn(Field $f) => [$f->id, $f->type], $schema->fields))->toBe([
        ['your-name', 'text'],
        ['your-email', 'email'],
        ['your-phone', 'tel'],
        ['topic', 'select'],
        ['interests', 'checkbox'],
        ['newsletter', 'checkbox'],
        ['plan', 'radio'],
        ['your-message', 'textarea'],
        ['quantity', 'number'],
        ['consent', 'consent'],
        ['source', 'hidden'],
        ['attachment', 'file'],
    ])->and($schema->bridgeable())->toBeTrue()
        ->and($schema->title)->toBe('Contact')
        ->and($schema->provider)->toBe('cf7');
});

it('reads required, placeholder, default and length rules the way CF7 does', function () {
    $fields = (new Cf7Adapter(cf7source(['12' => contactForm()])))->getSchema('12')->fields;
    $byId = array_column(array_map(fn(Field $f) => ['id' => $f->id, 'f' => $f], $fields), 'f', 'id');

    expect($byId['your-name']->required)->toBeTrue()
        ->and($byId['your-name']->placeholder)->toBe('Your full name')
        ->and($byId['your-name']->default)->toBe('')
        ->and($byId['your-name']->maxLength)->toBe(400)       // CF7's text default
        ->and($byId['your-name']->label)->toBe('Name')        // "your-name" humanised
        ->and($byId['your-phone']->required)->toBeFalse()
        ->and($byId['your-phone']->maxLength)->toBe(20)
        ->and($byId['your-message']->minLength)->toBe(10)
        ->and($byId['your-message']->maxLength)->toBe(2000)
        ->and($byId['quantity']->min)->toBe('1')
        ->and($byId['quantity']->max)->toBe('10')
        ->and($byId['source']->default)->toBe('landing');
});

it('maps choices, the select prompt and checkbox multiplicity', function () {
    $fields = (new Cf7Adapter(cf7source(['12' => contactForm()])))->getSchema('12')->fields;
    $byId = array_column(array_map(fn(Field $f) => ['id' => $f->id, 'f' => $f], $fields), 'f', 'id');

    expect($byId['topic']->placeholder)->toBe('Choose a topic')
        ->and(array_map(fn($c) => $c->value, $byId['topic']->choices))->toBe(['Sales', 'Support'])
        ->and($byId['interests']->multiple)->toBeTrue()
        ->and($byId['newsletter']->multiple)->toBeFalse()   // "exclusive" checkbox
        ->and($byId['plan']->multiple)->toBeFalse();
});

it('pre-selects static choice defaults by 1-based index and skips request-dependent ones', function () {
    $schema = (new Cf7Adapter(cf7source(['1' => ['title' => 'T', 'tags' => [
        cf7tag('radio', 'plan', ['default:2'], ['Free', 'Pro']),
        cf7tag('checkbox', 'tags', ['default:1_3'], ['a', 'b', 'c']),
        cf7tag('radio', 'single', ['default:1_2'], ['x', 'y']),     // one value only
        cf7tag('select', 'from-url', ['default:get'], ['p', 'q']),   // per request: ignored
        cf7tag('select', 'topic', ['first_as_label', 'default:1'], ['Pick', 's']),
    ]]])))->getSchema('1');
    $selected = [];
    foreach ($schema->fields as $f) {
        $selected[$f->id] = array_map(fn($c) => $c->value, array_values(array_filter($f->choices, fn($c) => $c->selected)));
    }

    expect($selected)->toBe([
        'plan' => ['Pro'],
        'tags' => ['a', 'c'],
        'single' => ['x'],
        'from-url' => [],
        'topic' => [],      // index 1 is the prompt, which is not a choice
    ]);
});

it('uses the acceptance text as the consent label, stripped of HTML, required unless optional', function () {
    $schema = (new Cf7Adapter(cf7source(['1' => ['title' => 'T', 'tags' => [
        cf7tag('acceptance', 'consent', [], [], 'I agree to the <a href="/privacy">privacy policy</a>.'),
        cf7tag('acceptance', 'marketing', ['optional'], [], 'Send me news'),
    ]]])))->getSchema('1');

    expect($schema->fields[0]->label)->toBe('I agree to the privacy policy.')
        ->and($schema->fields[0]->required)->toBeTrue()
        ->and($schema->fields[1]->required)->toBeFalse();
});

it('flags unsupported fields so the form falls back to embed mode', function () {
    $schema = (new Cf7Adapter(cf7source(['1' => ['title' => 'Jobs', 'tags' => [
        cf7tag('text*', 'your-name'),
        cf7tag('quiz', 'human'),
        cf7tag('checkbox', 'other', ['free_text'], ['A', 'Other']),
        cf7tag('stripe', 'pay'),
    ]]])))->getSchema('1');

    expect($schema->bridgeable())->toBeFalse()
        ->and(array_map(fn(Field $f) => $f->id, $schema->unsupportedFields()))->toBe(['human', 'other', 'pay'])
        ->and($schema->fields[1]->unsupportedReason)->toContain('Quiz');
});

it('maps file tags with CF7\'s own type and size rules', function () {
    $schema = (new Cf7Adapter(cf7source(['1' => ['title' => 'Jobs', 'tags' => [
        cf7tag('file*', 'cv', ['limit:2mb', 'filetypes:pdf|.DOCX|image/png']),
        cf7tag('file', 'photo'),
        cf7tag('file', 'tiny', ['limit:300kb']),
        cf7tag('file', 'raw', ['limit:5000']),
    ]]])))->getSchema('1');
    [$cv, $photo, $tiny, $raw] = $schema->fields;

    expect($schema->bridgeable())->toBeTrue()
        ->and([$cv->type, $cv->required, $cv->multiple])->toBe(['file', true, false])
        ->and($cv->accept)->toBe(['.pdf', '.docx', 'image/png'])
        ->and($cv->maxBytes)->toBe(2 * 1024 * 1024)
        // CF7's defaults: audio, video and images, 1 MB.
        ->and($photo->accept)->toBe(['audio/*', 'video/*', 'image/*'])
        ->and($photo->maxBytes)->toBe(1024 * 1024)
        ->and($tiny->maxBytes)->toBe(300 * 1024)
        ->and($raw->maxBytes)->toBe(5000);
});

it('hands one uploaded file per tag to CF7 as $_FILES entries', function () {
    $source = cf7source(['1' => ['title' => 'Jobs', 'tags' => [cf7tag('file*', 'cv')]]]);
    $cv = new UploadedFile('cv.pdf', 'application/pdf', '/tmp/php123', UPLOAD_ERR_OK, 42);
    (new Cf7Adapter($source))->submit('1', [], [], ['cv' => [$cv, new UploadedFile('b.pdf', 'application/pdf', '/tmp/php456', 0, 1)]]);

    expect($source->submittedFiles)->toBe(['cv' => ['name' => 'cv.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/php123', 'error' => 0, 'size' => 42]]);
});

it('keeps the first tag when CF7 repeats a name', function () {
    $schema = (new Cf7Adapter(cf7source(['1' => ['title' => 'T', 'tags' => [
        cf7tag('text', 'dup', ['placeholder'], ['first']),
        cf7tag('text', 'dup', ['placeholder'], ['second']),
    ]]])))->getSchema('1');

    expect($schema->fields)->toHaveCount(1)
        ->and($schema->fields[0]->placeholder)->toBe('first');
});

it('passes the site captcha integration through', function () {
    expect((new Cf7Adapter(cf7source(['1' => contactForm()], 'turnstile')))->getSchema('1')->captcha)->toBe('turnstile');
});

it('throws FormNotFound for an unknown form', function () {
    (new Cf7Adapter(cf7source([])))->getSchema('99');
})->throws(FormNotFound::class);

it('produces a stable hash that changes when the form changes', function () {
    $a = new Cf7Adapter(cf7source(['1' => contactForm()]));
    $changed = contactForm();
    $changed['tags'][1] = cf7tag('email', 'your-email'); // no longer required

    expect($a->getSchema('1')->hash())->toBe($a->getSchema('1')->hash())
        ->and((new Cf7Adapter(cf7source(['1' => $changed])))->getSchema('1')->hash())->not->toBe($a->getSchema('1')->hash());
});

it('returns the plugin markup for embed mode and refuses unknown forms', function () {
    $adapter = new Cf7Adapter(cf7source(['1' => contactForm()]));

    expect($adapter->embedMarkup('1'))->toContain('wpcf7-form');
    expect(fn() => $adapter->embedMarkup('2'))->toThrow(FormNotFound::class);
});

it('exposes the CF7 Turnstile widget for pass-through and its nonce for logged-in users', function () {
    $source = cf7source(['1' => contactForm()], 'turnstile');
    $source->siteKey = '0x4AAAAAAA-public';
    $source->hidden = ['_wpnonce' => 'abc'];
    $extras = (new Cf7Adapter($source))->renderExtras('1');

    expect($extras->captcha?->siteKey)->toBe('0x4AAAAAAA-public')
        ->and($extras->captcha?->responseField)->toBe('_wpcf7_turnstile_response')
        ->and($extras->hidden)->toBe(['_wpnonce' => 'abc'])
        ->and((new Cf7Adapter(cf7source(['1' => contactForm()])))->renderExtras('1')->captcha)->toBeNull();
});

it('refuses render extras and submissions for unknown forms', function () {
    $adapter = new Cf7Adapter(cf7source([]));

    expect(fn() => $adapter->renderExtras('9'))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->submit('9', [], []))->toThrow(FormNotFound::class);
});

it('pins CF7 errors on a file field, which never appears among the values', function () {
    $source = cf7source(['1' => ['title' => 'Jobs', 'tags' => [cf7tag('text*', 'your-name'), cf7tag('file*', 'cv')]]]);
    $source->result = ['status' => 'validation_failed', 'message' => 'One or more fields have an error.', 'invalid_fields' => [
        'cv' => ['reason' => 'You are not allowed to upload files of this type.'],
        'ghost' => ['reason' => 'not a field of this form'],
    ]];
    $result = (new Cf7Adapter($source))->submit('1', ['your-name' => 'Ada'], [])->toArray();

    expect($result['errors'])->toBe(['cv' => 'You are not allowed to upload files of this type.']);
});
