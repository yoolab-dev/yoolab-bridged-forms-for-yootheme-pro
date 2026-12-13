<?php

declare(strict_types=1);

use Bfforms\Adapter\FormNotFound;
use Bfforms\Joomla\ConvertForms\ConvertFormsAdapter;
use Bfforms\Schema\Field;

require_once __DIR__ . '/../Support/ConvertFormsFakes.php';

/** @return array<string, Field> */
function cfFields(ConvertFormsAdapter $adapter): array
{
    $out = [];
    foreach ($adapter->getSchema('1')->fields as $f) {
        $out[$f->id] = $f;
    }

    return $out;
}

it('lists forms and reports availability', function () {
    $adapter = new ConvertFormsAdapter(cfsource(['1' => cfForm(), '5' => ['title' => '', 'fields' => [], 'params' => []]]));

    expect(array_map(fn($r) => $r->toArray(), $adapter->listForms()))->toBe([
        ['id' => '1', 'title' => 'Bridge CF all types'],
        ['id' => '5', 'title' => '#5'],
    ])->and($adapter->available())->toBeTrue()
        ->and((new ConvertFormsAdapter(cfsource([], false)))->available())->toBeFalse()
        ->and($adapter->id())->toBe('convertforms');
});

it('maps every free field type in form order and skips layout fields and the button', function () {
    $schema = (new ConvertFormsAdapter(cfsource(['1' => cfForm()])))->getSchema('1');

    expect(array_map(fn(Field $f) => [$f->id, $f->type], $schema->fields))->toBe([
        ['your_name', 'text'],
        ['email', 'email'],
        ['phone', 'tel'],
        ['website', 'url'],
        ['topic', 'select'],
        ['interests', 'checkbox'],
        ['plan', 'radio'],
        ['seats', 'number'],
        ['message', 'textarea'],
        ['consent', 'consent'],
        ['source', 'hidden'],
    ])->and($schema->bridgeable())->toBeTrue()
        ->and($schema->provider)->toBe('convertforms');
});

it('reads labels, required, choices and rules from the field settings', function () {
    $f = cfFields(new ConvertFormsAdapter(cfsource(['1' => cfForm()])));

    expect($f['your_name']->required)->toBeTrue()
        ->and($f['your_name']->maxLength)->toBe(80)
        ->and($f['your_name']->placeholder)->toBe('Your full name')
        ->and($f['phone']->required)->toBeFalse()
        ->and($f['topic']->placeholder)->toBe('Choose a topic')
        // An empty choice value posts the label.
        ->and(array_map(fn($c) => $c->value, $f['topic']->choices))->toBe(['Sales', 'Support'])
        ->and($f['plan']->choices[0]->selected)->toBeTrue()
        ->and($f['interests']->multiple)->toBeTrue()
        ->and([$f['seats']->min, $f['seats']->max])->toBe(['1', '50'])
        ->and($f['message']->maxLength)->toBe(500)
        ->and($f['consent']->label)->toBe('I agree to the privacy policy.')
        ->and($f['consent']->required)->toBeTrue()
        ->and($f['source']->default)->toBe('landing');
});

it('treats a field saved without the setting as required, like Convert Forms', function () {
    $form = ['title' => 'D', 'params' => [], 'fields' => [
        ['key' => '0', 'type' => 'text', 'name' => 'a', 'label' => 'A'],
        ['key' => '1', 'type' => 'hidden', 'name' => 'b', 'label' => 'B'],
        ['key' => '2', 'type' => 'text', 'label' => 'Unnamed', 'required' => '0'],
    ]];
    $f = cfFields(new ConvertFormsAdapter(cfsource(['1' => $form])));

    expect($f['a']->required)->toBeTrue()
        ->and($f['b']->required)->toBeFalse()
        // Convert Forms' own fallback name for a field without one.
        ->and(array_keys($f))->toBe(['a', 'b', 'text_2']);
});

it('marks captcha and upload fields as unsupported', function () {
    $form = ['title' => 'M', 'params' => [], 'fields' => [
        ['key' => '0', 'type' => 'fileupload', 'name' => 'cv', 'label' => 'CV'],
        ['key' => '1', 'type' => 'turnstile', 'name' => 'ts', 'label' => 'Captcha'],
    ]];
    $schema = (new ConvertFormsAdapter(cfsource(['1' => $form])))->getSchema('1');

    expect(array_map(fn(Field $f) => $f->type, $schema->fields))->toBe([Field::UNSUPPORTED, Field::UNSUPPORTED])
        ->and($schema->fields[1]->unsupportedReason)->toContain('embed mode');
});

it('posts values the way Convert Forms markup does, consent as the box value', function () {
    $source = cfsource(['1' => cfForm()]);
    $result = (new ConvertFormsAdapter($source))->submit('1', [
        'your_name' => 'Ada',
        'email' => 'ada@analytical-engine.dev',
        'topic' => 'Sales',
        'interests' => ['Code'],
        'plan' => 'Pro',
        'message' => 'Hello',
        'consent' => '1',
        'source' => 'landing',
    ], ['_cf_token' => 't0k']);

    expect($source->submitted)->toBe([
        'your_name' => 'Ada',
        'email' => 'ada@analytical-engine.dev',
        'topic' => 'Sales',
        'interests' => ['Code'],
        'plan' => 'Pro',
        'message' => 'Hello',
        'consent' => ['I agree to the privacy policy.'],
        'source' => 'landing',
    ])->and($source->submittedTokens)->toBe(['_cf_token' => 't0k'])
        ->and($result->toArray())->toMatchArray(['status' => 'sent', 'message' => 'Thanks, Convert Forms got it.']);
});

it('pins "Label: message" errors to that field', function () {
    $source = cfsource(['1' => cfForm()]);
    $source->result = ['ok' => false, 'error' => 'Email: Invalid email address', 'thrownBy' => 'field.email'];
    $result = (new ConvertFormsAdapter($source))->submit('1', [], [])->toArray();

    expect($result)->toMatchArray(['status' => 'invalid', 'message' => 'Email: Invalid email address', 'errors' => ['email' => 'Invalid email address']]);
});

it('answers spam rules and token failures as a form-level error', function () {
    $source = cfsource(['1' => cfForm()]);
    $source->result = ['ok' => false, 'error' => 'Honeypot not found in submission', 'thrownBy' => 'validation.honeypot'];

    expect((new ConvertFormsAdapter($source))->submit('1', [], [])->toArray())
        ->toMatchArray(['status' => 'error', 'message' => 'Honeypot not found in submission']);
});

it('prints the token field it is given and declares it as a token', function () {
    $source = cfsource(['1' => cfForm()]);
    $source->hidden = ['_cf_token' => 'abc'];
    $adapter = new ConvertFormsAdapter($source);

    expect($adapter->renderExtras('1')->hidden)->toBe(['_cf_token' => 'abc'])
        ->and($adapter->tokenFields())->toBe(['_cf_token'])
        ->and($adapter->embedHints()->toArray())->toMatchArray(['response' => 'cf-response', 'ok' => ['cf-success'], 'sentEvent' => 'success']);
});

it('throws FormNotFound for an unknown form', function () {
    $adapter = new ConvertFormsAdapter(cfsource(['1' => cfForm()]));

    expect(fn() => $adapter->getSchema('9'))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->submit('9', [], []))->toThrow(FormNotFound::class);
});

it('shows Convert Forms validation messages to the visitor, never internal errors', function () {
    $source = Bfforms\Joomla\ConvertForms\JoomlaConvertFormsSource::class;

    expect($source::forVisitor(new Exception('Email: Invalid email address'), ''))->toBeTrue()
        ->and($source::forVisitor(new Exception('Email: Invalid email address'), 'Earlier unrelated error'))->toBeTrue()
        // The model's failed save: its text comes from the database layer.
        ->and($source::forVisitor(new Exception('Save failed: Duplicate entry'), 'Save failed: Duplicate entry'))->toBeFalse()
        ->and($source::forVisitor(new RuntimeException('Table #__convertforms_conversions does not exist'), ''))->toBeFalse()
        ->and($source::forVisitor(new UnexpectedValueException('x'), ''))->toBeFalse();
});
