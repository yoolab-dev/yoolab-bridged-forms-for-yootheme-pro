<?php

declare(strict_types=1);

use Bfforms\Adapter\FormNotFound;
use Bfforms\Schema\Field;
use Bfforms\Submit\UploadedFile;
use Bfforms\WordPress\Gf\GfAdapter;

require_once __DIR__ . '/../Support/GfFakes.php';

/** @return array<string, Field> */
function gfFields(GfAdapter $adapter): array
{
    $out = [];
    foreach ($adapter->getSchema('1')->fields as $f) {
        $out[$f->id] = $f;
    }

    return $out;
}

it('lists forms and reports availability', function () {
    $adapter = new GfAdapter(gfsource(['1' => gfForm(), '4' => ['title' => '', 'fields' => []]]));

    expect(array_map(fn($r) => $r->toArray(), $adapter->listForms()))->toBe([
        ['id' => '1', 'title' => 'Bridge GF all types'],
        ['id' => '4', 'title' => '#4'],
    ])->and($adapter->available())->toBeTrue()
        ->and((new GfAdapter(gfsource([], false)))->available())->toBeFalse()
        ->and($adapter->id())->toBe('gf');
});

it('maps every supported Gravity Forms type in form order and skips layout fields', function () {
    $schema = (new GfAdapter(gfsource(['1' => gfForm()])))->getSchema('1');

    expect(array_map(fn(Field $f) => [$f->id, $f->type], $schema->fields))->toBe([
        ['1.3', 'text'],
        ['1.6', 'text'],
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
    ])->and($schema->bridgeable())->toBeTrue()
        ->and($schema->provider)->toBe('gf')
        ->and($schema->title)->toBe('Bridge GF all types');
});

it('reads labels, required, choices and rules from the field settings', function () {
    $f = gfFields(new GfAdapter(gfsource(['1' => gfForm()])));

    expect($f['1.3']->label)->toBe('Name — First')
        ->and($f['1.3']->required)->toBeTrue()
        ->and($f['1.6']->required)->toBeTrue()
        ->and($f['2']->required)->toBeTrue()
        ->and($f['3']->required)->toBeFalse()
        ->and($f['5']->placeholder)->toBe('Choose a topic')
        ->and(array_map(fn($c) => [$c->value, $c->selected], $f['5']->choices))->toBe([['sales', false], ['support', true]])
        ->and($f['6']->multiple)->toBeTrue()
        ->and($f['7']->multiple)->toBeTrue()
        ->and($f['8']->multiple)->toBeFalse()
        ->and($f['9']->min)->toBe('1')
        ->and($f['9']->max)->toBe('50')
        ->and($f['11']->maxLength)->toBe(500)
        ->and($f['12']->label)->toBe('I agree to the privacy policy.')
        ->and($f['12']->required)->toBeTrue()
        ->and($f['13']->default)->toBe('landing')
        ->and($f['16']->maxLength)->toBe(80)
        ->and($f['16']->placeholder)->toBe('Your company');
});

it('marks types it cannot bridge as unsupported, with a reason', function () {
    $form = ['title' => 'Mixed', 'fields' => [
        ['id' => 2, 'type' => 'email', 'label' => 'Email', 'emailConfirmEnabled' => true],
        ['id' => 3, 'type' => 'radio', 'label' => 'Pick', 'enableOtherChoice' => true, 'choices' => []],
        ['id' => 4, 'type' => 'date', 'label' => 'When', 'dateType' => 'datedropdown'],
        ['id' => 5, 'type' => 'product', 'label' => 'Item'],
        ['id' => 6, 'type' => 'text', 'label' => 'Admin only', 'visibility' => 'administrative'],
    ]];
    $schema = (new GfAdapter(gfsource(['1' => $form])))->getSchema('1');

    expect(array_map(fn(Field $f) => [$f->id, $f->type], $schema->fields))->toBe([
        ['2', Field::UNSUPPORTED], ['3', Field::UNSUPPORTED],
        ['4', Field::UNSUPPORTED], ['5', Field::UNSUPPORTED],
    ])->and($schema->bridgeable())->toBeFalse()
        ->and($schema->fields[0]->unsupportedReason)->toContain('confirmation');
});

it('maps a single-file upload with its extensions and MB limit, and posts it as $_FILES[input_<id>]', function () {
    $form = ['title' => 'Jobs', 'fields' => [
        ['id' => 7, 'type' => 'fileupload', 'label' => 'CV', 'isRequired' => true, 'allowedExtensions' => 'pdf, .DOCX,', 'maxFileSize' => 2],
        ['id' => 8, 'type' => 'fileupload', 'label' => 'Photo', 'allowedExtensions' => '', 'maxFileSize' => ''],
    ]];
    $source = gfsource(['1' => $form]);
    $adapter = new GfAdapter($source);
    [$cv, $photo] = $adapter->getSchema('1')->fields;

    expect([$cv->type, $cv->required, $cv->accept, $cv->maxBytes])->toBe(['file', true, ['.pdf', '.docx'], 2 * 1024 * 1024])
        ->and([$photo->accept, $photo->maxBytes])->toBe([[], null]);

    $adapter->submit('1', [], [], ['7' => [new UploadedFile('cv.pdf', 'application/pdf', '/tmp/phpX', 0, 9)]]);
    expect($source->submittedFiles)->toBe(['input_7' => ['name' => 'cv.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/phpX', 'error' => 0, 'size' => 9]]);
});

it('maps a multiple-files upload with its file limit, and posts the files in the list shape of input_<id>[]', function () {
    $form = ['title' => 'Docs', 'fields' => [
        ['id' => 3, 'type' => 'fileupload', 'label' => 'Docs', 'multipleFiles' => true, 'maxFiles' => '3', 'allowedExtensions' => 'png,txt'],
        ['id' => 4, 'type' => 'fileupload', 'label' => 'More', 'multipleFiles' => true, 'maxFiles' => ''],
    ]];
    $source = gfsource(['1' => $form]);
    $adapter = new GfAdapter($source);
    [$docs, $more] = $adapter->getSchema('1')->fields;

    expect([$docs->type, $docs->multiple, $docs->maxFiles, $docs->accept])->toBe(['file', true, 3, ['.png', '.txt']])
        ->and([$more->multiple, $more->maxFiles])->toBe([true, null]);

    $adapter->submit('1', [], [], ['3' => [
        new UploadedFile('a.png', 'image/png', '/tmp/phpA', 0, 4),
        new UploadedFile('b.txt', 'text/plain', '/tmp/phpB', 0, 5),
    ]]);
    expect($source->submittedFiles)->toBe(['input_3' => [
        'name' => ['a.png', 'b.txt'], 'type' => ['image/png', 'text/plain'], 'tmp_name' => ['/tmp/phpA', '/tmp/phpB'], 'error' => [0, 0], 'size' => [4, 5],
    ]]);
});

it('posts values under the input names Gravity Forms own markup uses', function () {
    $source = gfsource(['1' => gfForm()]);
    $result = (new GfAdapter($source))->submit('1', [
        '1.3' => 'Ada',
        '1.6' => 'Lovelace',
        '2' => 'ada@example.com',
        '5' => 'sales',
        '6' => ['theme', 'plugin'],
        '7' => ['code'],
        '8' => 'pro',
        '10' => '2026-12-25',
        '11' => 'Hello there',
        '12' => '1',
        '13' => 'landing',
    ], []);

    expect($source->submitted)->toBe([
        'input_1_3' => 'Ada',
        'input_1_6' => 'Lovelace',
        'input_2' => 'ada@example.com',
        'input_5' => 'sales',
        'input_6' => ['theme', 'plugin'],
        'input_7_2' => 'code',
        'input_8' => 'pro',
        'input_10' => '25/12/2026',
        'input_11' => 'Hello there',
        'input_12_1' => '1',
        'input_12_2' => 'I agree to the privacy policy.',
        'input_12_3' => '3',
        'input_13' => 'landing',
    ])->and($result->toArray())->toMatchArray(['status' => 'sent', 'message' => 'Thanks, we got it.']);
});

it('leaves an unchecked consent out, so Gravity Forms rejects it', function () {
    $source = gfsource(['1' => gfForm()]);
    (new GfAdapter($source))->submit('1', ['12' => ''], []);

    expect($source->submitted)->not->toHaveKey('input_12_1');
});

it('maps validation errors to bridge field ids, a Name error to its first visible input', function () {
    $source = gfsource(['1' => gfForm()]);
    $source->result = ['is_valid' => false, 'validation_messages' => [
        '1' => 'This field is required. Please complete the following fields: First, Last.',
        '2' => 'This field is required.',
        '12' => 'This field is required.',
    ]];
    $result = (new GfAdapter($source))->submit('1', [], [])->toArray();

    expect($result['status'])->toBe('invalid')
        ->and($result['message'])->toBe('There was a problem with your submission. Please review the fields below.')
        ->and($result['errors'])->toBe([
            '1.3' => 'This field is required. Please complete the following fields: First, Last.',
            '2' => 'This field is required.',
            '12' => 'This field is required.',
        ]);
});

it('turns a WP_Error into an error and a redirect confirmation into a plain success', function () {
    $source = gfsource(['1' => gfForm()]);
    $adapter = new GfAdapter($source);

    $source->result = ['error' => 'Your form could not be found'];
    expect($adapter->submit('1', [], [])->toArray()['status'])->toBe('error');

    $source->result = ['is_valid' => true, 'confirmation_type' => 'redirect', 'confirmation_redirect' => 'https://example.com/thanks'];
    expect($adapter->submit('1', [], [])->toArray())->toMatchArray(['status' => 'sent', 'message' => '']);
});

it('never reports a saved draft as a sent form', function () {
    $source = gfsource(['1' => gfForm()]);
    $source->result = ['is_valid' => true, 'page_number' => 1, 'confirmation_message' => 'Use this link to return', 'confirmation_type' => 'message',
        'entry_id' => null, 'is_spam' => null, 'resume_token' => '045f941cc4c04d479556bab1db6d3495'];

    expect((new GfAdapter($source))->submit('1', [], [])->toArray()['status'])->toBe('error');
});

it('throws FormNotFound for an unknown form', function () {
    $adapter = new GfAdapter(gfsource(['1' => gfForm()]));

    expect(fn() => $adapter->getSchema('9'))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->submit('9', [], []))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->embedMarkup('9'))->toThrow(FormNotFound::class);
});

it('prints a nonce for logged-in visitors and refuses a submission without it', function () {
    $form = ['title' => 'Signed in', 'fields' => [['id' => 1, 'type' => 'text', 'label' => 'Name']]];
    $guest = gfsource(['1' => $form]);
    $member = gfsource(['1' => $form]);
    $member->nonce = 'n0nce';

    expect((new GfAdapter($guest))->renderExtras('1')->hidden)->toBe([])
        ->and((new GfAdapter($member))->renderExtras('1')->hidden)->toBe([GfAdapter::NONCE_FIELD => 'n0nce'])
        ->and((new GfAdapter($member))->tokenFields())->toBe([GfAdapter::NONCE_FIELD]);

    $refused = (new GfAdapter($member))->submit('1', ['1' => 'Ada'], [GfAdapter::NONCE_FIELD => 'forged']);
    expect($refused->status)->toBe('error')->and($member->submitted)->toBeNull();

    (new GfAdapter($member))->submit('1', ['1' => 'Ada'], [GfAdapter::NONCE_FIELD => 'n0nce']);
    (new GfAdapter($guest))->submit('1', ['1' => 'Ada'], []);
    expect($member->submitted)->not->toBeNull()->and($guest->submitted)->not->toBeNull();
});

it('names the field when the server refused one of several files', function () {
    $source = gfsource(['1' => ['title' => 'Docs', 'fields' => [['id' => 3, 'type' => 'fileupload', 'label' => 'Docs', 'multipleFiles' => true]]]]);
    $result = (new GfAdapter($source))->submit('1', [], [], ['3' => [
        new UploadedFile('a.png', 'image/png', '/tmp/phpA', 0, 4),
        new UploadedFile('big.png', '', '', UPLOAD_ERR_INI_SIZE, 0),
    ]]);

    expect($result->status)->toBe('invalid')
        ->and($result->errors)->toBe(['3' => 'This file is too large.']);
});
