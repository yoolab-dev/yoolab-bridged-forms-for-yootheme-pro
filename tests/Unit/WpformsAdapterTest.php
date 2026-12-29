<?php

declare(strict_types=1);

use Bfforms\Adapter\FormNotFound;
use Bfforms\Schema\Field;
use Bfforms\Submit\UploadedFile;
use Bfforms\WordPress\Wpforms\WpformsAdapter;

require_once __DIR__ . '/../Support/WpformsFakes.php';

/** @return array<string, Field> */
function wpfFields(WpformsAdapter $adapter): array
{
    $out = [];
    foreach ($adapter->getSchema('1010')->fields as $f) {
        $out[$f->id] = $f;
    }

    return $out;
}

it('lists forms and reports availability', function () {
    $adapter = new WpformsAdapter(wpfsource(['1010' => wpfForm(), '3' => ['title' => '', 'fields' => [], 'settings' => []]]));

    expect(array_map(fn($r) => $r->toArray(), $adapter->listForms()))->toBe([
        ['id' => '1010', 'title' => 'Bridge WPF all types'],
        ['id' => '3', 'title' => '#3'],
    ])->and($adapter->available())->toBeTrue()
        ->and((new WpformsAdapter(wpfsource([], false)))->available())->toBeFalse()
        ->and($adapter->id())->toBe('wpforms');
});

it('maps every supported WPForms type in form order and skips layout fields', function () {
    $schema = (new WpformsAdapter(wpfsource(['1010' => wpfForm()])))->getSchema('1010');

    expect(array_map(fn(Field $f) => [$f->id, $f->type], $schema->fields))->toBe([
        ['1.first', 'text'],
        ['1.last', 'text'],
        ['2', 'email'],
        ['3', 'tel'],
        ['4', 'url'],
        ['5', 'select'],
        ['6', 'select'],
        ['7', 'checkbox'],
        ['8', 'radio'],
        ['9', 'number'],
        ['10', 'date'],
        ['11', 'textarea'],
        ['12', 'consent'],
        ['13', 'hidden'],
        ['16', 'text'],
        ['17', 'number'],
    ])->and($schema->bridgeable())->toBeTrue()
        ->and($schema->provider)->toBe('wpforms')
        ->and($schema->title)->toBe('Bridge WPF all types');
});

it('reads labels, required, choices and rules from the field settings', function () {
    $f = wpfFields(new WpformsAdapter(wpfsource(['1010' => wpfForm()])));

    expect($f['1.first']->label)->toBe('Name — First')
        ->and($f['1.first']->required)->toBeTrue()
        ->and($f['1.last']->required)->toBeTrue()
        ->and($f['2']->required)->toBeTrue()
        ->and($f['3']->required)->toBeFalse()
        ->and($f['5']->placeholder)->toBe('Choose a topic')
        // Without "show values", WPForms posts the label.
        ->and(array_map(fn($c) => [$c->value, $c->selected], $f['5']->choices))->toBe([['Sales', false], ['Support', true]])
        ->and($f['5']->multiple)->toBeFalse()
        ->and($f['6']->multiple)->toBeTrue()
        ->and($f['7']->multiple)->toBeTrue()
        ->and($f['8']->choices[0]->selected)->toBeTrue()
        ->and($f['11']->maxLength)->toBe(500)
        ->and($f['12']->label)->toBe('I agree to the privacy policy.')
        ->and($f['12']->required)->toBeTrue()
        ->and($f['13']->default)->toBe('landing')
        ->and($f['16']->maxLength)->toBe(80)
        ->and($f['16']->placeholder)->toBe('Your company')
        ->and([$f['17']->min, $f['17']->max, $f['17']->default])->toBe(['1', '10', '5']);
});

it('posts choice values instead of labels when "show values" is on', function () {
    $form = ['title' => 'V', 'settings' => [], 'fields' => [
        ['id' => '1', 'type' => 'select', 'label' => 'Topic', 'show_values' => '1', 'choices' => [1 => ['label' => 'Sales', 'value' => 'sales']]],
    ]];

    expect((new WpformsAdapter(wpfsource(['1' => $form])))->getSchema('1')->fields[0]->choices[0]->value)->toBe('sales');
});

it('marks what it cannot bridge as unsupported, with a reason', function () {
    $form = ['title' => 'Mixed', 'settings' => [], 'fields' => [
        ['id' => '2', 'type' => 'email', 'label' => 'Email', 'confirmation' => '1'],
        ['id' => '3', 'type' => 'radio', 'label' => 'Pick', 'choices' => [1 => ['label' => 'A'], 2 => ['label' => 'Other', 'other' => '1']]],
        ['id' => '4', 'type' => 'date-time', 'label' => 'When', 'format' => 'date-time'],
        ['id' => '5', 'type' => 'select', 'label' => 'Post', 'dynamic_choices' => 'post_type', 'choices' => []],
        ['id' => '6', 'type' => 'pagebreak', 'label' => 'Next'],
    ]];
    $schema = (new WpformsAdapter(wpfsource(['1' => $form])))->getSchema('1');

    expect(array_map(fn(Field $f) => $f->type, $schema->fields))->toBe(array_fill(0, 5, Field::UNSUPPORTED))
        ->and($schema->bridgeable())->toBeFalse()
        ->and($schema->fields[0]->unsupportedReason)->toContain('confirmation');
});

it('posts values the way WPForms own markup does, every field present', function () {
    $source = wpfsource(['1010' => wpfForm()]);
    $result = (new WpformsAdapter($source))->submit('1010', [
        '1.first' => 'Ada',
        '1.last' => 'Lovelace',
        '2' => 'ada@analytical-engine.dev',
        '5' => 'Support',
        '6' => ['Theme', 'Plugin'],
        '7' => ['Code'],
        '8' => 'Pro',
        '10' => '2026-12-25',
        '11' => 'Hello there',
        '12' => '1',
        '13' => 'landing',
        '17' => '5',
    ], ['_wpforms_nonce' => 'n0nce']);

    expect($source->submitted)->toBe([
        '1' => ['first' => 'Ada', 'last' => 'Lovelace'],
        '2' => 'ada@analytical-engine.dev',
        '3' => '',
        '4' => '',
        '5' => 'Support',
        '6' => ['Theme', 'Plugin'],
        '7' => ['Code'],
        '8' => 'Pro',
        '9' => '',
        '10' => ['date' => '25/12/2026'],
        '11' => 'Hello there',
        '12' => ['I agree to the privacy policy.'],
        '13' => 'landing',
        '16' => '',
        '17' => '5',
    ])->and($source->submittedTokens)->toBe(['_wpforms_nonce' => 'n0nce'])
        ->and($result->toArray())->toMatchArray(['status' => 'sent', 'message' => 'Thanks, WPForms got it.']);
});

it('sends an empty Name and an unchecked consent so WPForms flags them as required', function () {
    $source = wpfsource(['1010' => wpfForm()]);
    (new WpformsAdapter($source))->submit('1010', ['12' => ''], []);

    expect($source->submitted['1'])->toBe(['first' => '', 'last' => ''])
        ->and($source->submitted['12'])->toBe('')
        ->and($source->submitted['6'])->toBe([]);
});

it('maps field errors, Name and Date sub-errors included, to bridge field ids', function () {
    $source = wpfsource(['1010' => wpfForm()]);
    $source->result = ['errors' => [
        1 => ['first' => 'This field is required.', 'last' => 'This field is required.'],
        2 => 'The provided email is not valid.',
        10 => ['date' => 'This field is required.'],
        'header' => 'Form has not been submitted, please see the errors below.',
    ], 'entryId' => 0, 'confirmation' => '', 'spam' => false];
    $result = (new WpformsAdapter($source))->submit('1010', [], [])->toArray();

    expect($result['status'])->toBe('invalid')
        ->and($result['message'])->toBe('Form has not been submitted, please see the errors below.')
        ->and($result['errors'])->toBe([
            '1.first' => 'This field is required.',
            '1.last' => 'This field is required.',
            '2' => 'The provided email is not valid.',
            '10' => 'This field is required.',
        ]);
});

it('answers a form-level rejection (spam, captcha, nonce) as an error with WPForms message', function () {
    $source = wpfsource(['1010' => wpfForm()]);
    $source->result = ['errors' => ['footer_styled' => 'The form could not be submitted due to a security issue.'], 'entryId' => 0, 'confirmation' => '', 'spam' => false];

    expect((new WpformsAdapter($source))->submit('1010', [], [])->toArray())
        ->toMatchArray(['status' => 'error', 'message' => 'The form could not be submitted due to a security issue.']);
});

it('passes the site Turnstile through only when the form has its captcha on', function () {
    $form = wpfForm();
    $source = wpfsource(['1010' => $form, '2' => ['settings' => ['recaptcha' => '1']] + $form]);
    $source->captcha = ['provider' => 'turnstile', 'siteKey' => '0xSITE'];
    $source->hidden = ['_wpforms_nonce' => 'n'];
    $adapter = new WpformsAdapter($source);

    $on = $adapter->renderExtras('2');
    expect($adapter->renderExtras('1010')->captcha)->toBeNull()
        ->and($on->captcha?->siteKey)->toBe('0xSITE')
        ->and($on->captcha?->responseField)->toBe('cf-turnstile-response')
        ->and($on->hidden)->toBe(['_wpforms_nonce' => 'n'])
        ->and($adapter->tokenFields())->toContain('_wpforms_nonce', 'cf-turnstile-response');

    $source->captcha = ['provider' => 'recaptcha', 'siteKey' => 'x'];
    expect($adapter->renderExtras('2')->captcha)->toBeNull();
});

it('points the embed script at the confirmation class the site actually renders', function () {
    expect((new WpformsAdapter(wpfsource([])))->embedHints()->toArray())
        ->toMatchArray(['response' => 'wpforms-confirmation-container-full', 'ok' => [], 'fail' => []]);
});

it('throws FormNotFound for an unknown form', function () {
    $adapter = new WpformsAdapter(wpfsource(['1010' => wpfForm()]));

    expect(fn() => $adapter->getSchema('9'))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->submit('9', [], []))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->renderExtras('9'))->toThrow(FormNotFound::class);
});

it('maps classic and modern upload fields; a classic file goes to $_FILES, modern files to the staging list', function () {
    $form = ['title' => 'Jobs', 'fields' => [
        ['id' => '3', 'type' => 'file-upload', 'label' => 'CV', 'required' => '1', 'style' => 'classic', 'extensions' => 'pdf, PNG', 'max_size' => '2MB'],
        ['id' => '4', 'type' => 'file-upload', 'label' => 'Photos', 'style' => 'modern', 'max_file_number' => '3', 'extensions' => 'png'],
        ['id' => '5', 'type' => 'file-upload', 'label' => 'Any', 'extensions' => '', 'max_size' => ''],
        ['id' => '6', 'type' => 'file-upload', 'label' => 'One modern', 'style' => 'modern', 'max_file_number' => ''],
    ]];
    $source = wpfsource(['1010' => $form]);
    $adapter = new WpformsAdapter($source);
    [$cv, $photos, $any, $one] = $adapter->getSchema('1010')->fields;

    expect([$cv->type, $cv->required, $cv->accept, $cv->maxBytes])->toBe(['file', true, ['.pdf', '.png'], 2 * 1024 * 1024])
        ->and([$photos->type, $photos->multiple, $photos->maxFiles, $photos->accept])->toBe(['file', true, 3, ['.png']])
        ->and([$any->type, $any->accept, $any->maxBytes, $any->multiple])->toBe(['file', [], null, false])
        // WPForms: an empty max_file_number means one file.
        ->and([$one->type, $one->multiple, $one->maxFiles])->toBe(['file', false, null]);

    $adapter->submit('1010', [], [], [
        '3' => [new UploadedFile('cv.pdf', 'application/pdf', '/tmp/phpW', 0, 5)],
        '4' => [new UploadedFile('a.png', 'image/png', '/tmp/phpA', 0, 4), new UploadedFile('b.png', 'image/png', '/tmp/phpB', 0, 6)],
    ]);
    expect($source->submittedFiles)->toBe(['wpforms_1010_3' => ['name' => 'cv.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/phpW', 'error' => 0, 'size' => 5]])
        ->and($source->submittedModern)->toBe(['wpforms_1010_4' => [
            ['name' => 'a.png', 'type' => 'image/png', 'tmp_name' => '/tmp/phpA', 'error' => 0, 'size' => 4],
            ['name' => 'b.png', 'type' => 'image/png', 'tmp_name' => '/tmp/phpB', 'error' => 0, 'size' => 6],
        ]])
        // The entry carries no value for an upload field.
        ->and($source->submitted)->not->toHaveKey('3');
});

it('never sends a form without a file the server refused', function (int $error, string $message) {
    $source = wpfsource(['1010' => ['title' => 'Jobs', 'fields' => [['id' => '4', 'type' => 'file-upload', 'label' => 'Photos', 'style' => 'modern', 'max_file_number' => '3']]]]);
    $result = (new WpformsAdapter($source))->submit('1010', [], [], ['4' => [
        new UploadedFile('a.png', 'image/png', '/tmp/phpA', 0, 4),
        new UploadedFile('b.png', '', '', $error, 0),
    ]]);

    expect($result->status)->toBe('invalid')
        ->and($result->errors)->toBe(['4' => $message])
        ->and($source->submittedModern)->toBeEmpty();
})->with([
    'too large' => [UPLOAD_ERR_INI_SIZE, 'This file is too large.'],
    'cut off' => [UPLOAD_ERR_PARTIAL, 'This file could not be uploaded. Please try again.'],
]);
