<?php

declare(strict_types=1);

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Adapter\FormNotFound;
use Bfforms\Catalog\FormCatalog;
use Bfforms\Schema\Field;
use Bfforms\Schema\FormSchema;
use Bfforms\WordPress\Fluent\FluentAdapter;

require_once __DIR__ . '/../Support/FluentFakes.php';

/** @return array<string, Field> */
function ffFields(FormSchema $schema): array
{
    return array_column($schema->fields, null, 'id');
}

/** The schema of a form with only these elements. */
function ffSchema(array ...$elements): FormSchema
{
    return (new FluentAdapter(ffsource(['1' => ffForm($elements)])))->getSchema('1');
}

it('lists forms and reports availability', function () {
    $adapter = new FluentAdapter(ffsource(['4' => ffForm(), '3' => ffForm([], ['title' => ''])]));

    expect(array_map(fn($r) => $r->toArray(), $adapter->listForms()))->toBe([
        ['id' => '4', 'title' => 'All types'],
        ['id' => '3', 'title' => '#3'],
    ])->and($adapter->available())->toBeTrue()
        ->and([$adapter->id(), $adapter->title()])->toBe(['fluentform', 'Fluent Forms'])
        ->and($adapter->embedMarkup('4'))->toContain('fluentform_4');
});

it('shows and sends nothing of a Fluent Forms with known security holes', function (?string $version) {
    $source = ffsource(['4' => ffForm()], $version);
    $adapter = new FluentAdapter($source);

    expect($adapter->available())->toBeFalse()
        ->and($adapter->listForms())->toBe([])
        ->and(fn() => $adapter->getSchema('4'))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->embedMarkup('4'))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->renderExtras('4'))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->submit('4', ['email' => 'ada@example.com'], []))->toThrow(FormNotFound::class)
        ->and($source->submitted)->toBeNull();
})->with(['6.9.9', '6.0.0', 'not installed' => null]);

it('maps every element in form order, those in columns included, and skips texts', function () {
    $schema = (new FluentAdapter(ffsource(['4' => ffForm()])))->getSchema('4');

    expect(array_map(fn(Field $f) => [$f->id, $f->type], $schema->fields))->toBe([
        ['names.first_name', 'text'],
        ['names.last_name', 'text'],
        ['email', 'email'],
        ['subject', 'text'],
        ['website', 'url'],
        ['message', 'textarea'],
        ['seats', 'number'],
        ['topic', 'select'],
        ['days', 'select'],
        ['size', 'radio'],
        ['extras', 'checkbox'],
        ['day', 'date'],
        ['meeting', 'date'],
        ['campaign', 'hidden'],
        ['page_id', 'hidden'],
        ['terms', 'consent'],
        ['privacy', 'consent'],
        ['heard', Field::UNSUPPORTED],
        ['address_1', Field::UNSUPPORTED],
        ['vat', 'text'],
        ['email_repeat', 'email'],
        ['pro_phone', Field::UNSUPPORTED],
        ['pro_input_file', Field::UNSUPPORTED],
        ['pro_ratings', Field::UNSUPPORTED],
        ['pro_input_password', Field::UNSUPPORTED],
    ])->and([$schema->provider, $schema->formId, $schema->title, $schema->bridgeable()])->toBe(['fluentform', '4', 'All types', false]);
});

it('reads labels, required, choices and rules from the settings', function () {
    $f = ffFields((new FluentAdapter(ffsource(['4' => ffForm()])))->getSchema('4'));

    expect([$f['names.first_name']->label, $f['names.first_name']->required, $f['names.first_name']->placeholder])->toBe(['First Name', true, 'Enter Your First Name'])
        ->and($f['names.last_name']->required)->toBeFalse()
        ->and([$f['subject']->placeholder, $f['subject']->maxLength, $f['subject']->required])->toBe(['What is it about?', 80, true])
        // Labels are HTML in Fluent Forms, text here.
        ->and($f['message']->label)->toBe('Message to us')
        ->and($f['terms']->label)->toBe('I agree to the terms')
        ->and([$f['terms']->required, $f['privacy']->required])->toBe([true, false])
        ->and([$f['seats']->min, $f['seats']->max, $f['website']->min])->toBe(['2', '9', null])
        ->and(array_map(fn($c) => [$c->label, $c->value, $c->selected], $f['topic']->choices))->toBe([['Sales', 'sales', false], ['Support', 'support', false]])
        ->and([$f['topic']->placeholder, $f['topic']->multiple, $f['days']->multiple, $f['extras']->multiple, $f['size']->multiple])->toBe(['- Select -', false, true, true, false])
        ->and(array_map(fn($c) => $c->label, $f['extras']->choices))->toBe(['Ärmel', 'Logo & more'])
        ->and([$f['campaign']->default, $f['page_id']->default])->toBe(['spring', '']);
});

it('takes defaults and chosen options over, but no code that Fluent Forms fills in itself', function () {
    $options = ['advanced_options' => [['label' => 'A', 'value' => 'a'], ['label' => 'B', 'value' => 'b'], ['label' => '', 'value' => 'c']]];
    $f = ffFields(ffSchema(
        ffEl('input_text', 'city', [], ['value' => 'Porto', 'maxlength' => '']),
        ffEl('input_email', 'mail', [], ['value' => '{user.user_email}', 'maxlength' => '10']),
        ffEl('input_radio', 'one', $options, ['value' => 'b']),
        ffEl('input_checkbox', 'many', $options, ['value' => ['a', 'c']]),
        ffEl('input_date', 'day', ['date_format' => 'Y-m-d'], ['value' => '01/02/2027']),
    ));

    expect([$f['city']->default, $f['city']->maxLength, $f['mail']->default, $f['mail']->maxLength, $f['day']->default])->toBe(['Porto', null, '', null, ''])
        ->and(array_map(fn($c) => $c->selected, $f['one']->choices))->toBe([false, true, false])
        ->and(array_map(fn($c) => $c->selected, $f['many']->choices))->toBe([true, false, true])
        ->and($f['many']->choices[2]->label)->toBe('c');
});

it('falls back to the admin label, then to the name of the input', function () {
    $f = ffFields(ffSchema(
        ffEl('input_hidden', 'ref', ['label' => '', 'admin_field_label' => 'Reference']),
        ['element' => 'input_name', 'attributes' => ['name' => 'names'], 'settings' => [], 'fields' => [
            'first_name' => ['settings' => ['visible' => true, 'label' => '']],
            'middle_name' => ['settings' => ['visible' => 'true', 'label' => '', 'validation_rules' => ['required' => ['value' => '1']]]],
            'last_name' => ['settings' => ['visible' => false, 'label' => 'Last']],
        ]],
    ));

    expect(array_map(fn(Field $x) => [$x->label, $x->required], $f))->toBe([
        'ref' => ['Reference', false],
        'names.first_name' => ['First', false],
        'names.middle_name' => ['Middle', true],
    ]);
});

it('marks what it cannot bridge as unsupported, with a reason', function (array $element, string $reason) {
    $schema = ffSchema($element);

    expect($schema->fields)->toHaveCount(1)
        ->and($schema->fields[0]->type)->toBe(Field::UNSUPPORTED)
        ->and($schema->fields[0]->unsupportedReason)->toContain($reason)
        ->and($schema->bridgeable())->toBeFalse();
})->with([
    'an "Other" answer' => [ffEl('input_radio', 'x', ['enable_other_option' => 'yes']), '"Other"'],
    'choices in groups' => [ffEl('select', 'x', ['advanced_options' => [['label' => 'G', 'options' => [['label' => 'A', 'value' => 'a']]]]]), 'groups'],
    'a time of day' => [ffEl('input_date', 'x', ['date_format' => 'd/m/Y H:i']), 'without a time'],
    'a number format' => [ffEl('input_number', 'x', ['numeric_formatter' => 'comma_dot_style']), 'script'],
    'a calculation' => [ffEl('input_number', 'x', ['calculation_settings' => ['status' => true, 'formula' => '1+1']]), 'script'],
    'a Pro field' => [ffEl('phone', 'x'), 'Fluent Forms Pro'],
    'an upload' => [ffEl('input_file', 'x'), 'Fluent Forms Pro'],
    'steps' => [ffEl('form_step', ''), 'steps'],
    'reCAPTCHA' => [ffEl('recaptcha', 'g-recaptcha-response'), 'Turnstile'],
    'hCaptcha' => [ffEl('hcaptcha', 'h-captcha-response'), 'Turnstile'],
    'unknown element' => [ffEl('quantum_field', 'x'), '"quantum_field"'],
    'a field without a name' => [ffEl('input_text', ''), '"input_text"'],
]);

it('leaves out what has no input: texts, a captcha it passes through, terms without a tick box', function () {
    expect(ffSchema(
        ffEl('section_break', ''),
        ffEl('custom_html', ''),
        ffEl('shortcode', ''),
        ffEl('turnstile', 'cf-turnstile-response'),
        ffEl('terms_and_condition', 'terms', ['has_checkbox' => false, 'tnc_html' => 'Read this.']),
        ffEl('input_text', 'city'),
    )->fields)->toHaveCount(1);
});

it('neither shows nor sends a form with a payment or a conversational one', function (array $over) {
    $source = ffsource(['4' => ffForm([ffEl('input_email', 'email')], $over)]);
    $adapter = new FluentAdapter($source);
    $schema = $adapter->getSchema('4');

    expect([$schema->fields[0]->id, $schema->fields[0]->type])->toBe(['_form', Field::UNSUPPORTED])
        ->and($schema->fields[0]->unsupportedReason)->toContain('not supported')
        ->and($adapter->submit('4', ['email' => 'ada@example.com'], [])->status)->toBe('error')
        ->and($source->submitted)->toBeNull();
})->with(['payment' => [['payment' => true]], 'conversational' => [['conversational' => true]]]);

it('posts values the way Fluent Forms own markup does, every field present', function () {
    $source = ffsource(['4' => ffForm()]);
    $result = (new FluentAdapter($source))->submit('4', [
        'names.first_name' => 'Ada',
        'names.last_name' => "O'Hara",
        'email' => 'ada@analytical-engine.dev',
        'subject' => 'Engine',
        'message' => 'a \\ b',
        'topic' => 'sales',
        'days' => ['mon', 'fri'],
        'size' => 's',
        'extras' => ['logo'],
        'day' => '2026-12-25',
        'campaign' => 'spring',
        'terms' => '1',
        'pro_input_password' => 'forged',
    ], ['cf-turnstile-response' => 'tok'], [], '203.0.113.9');

    expect($source->submitted)->toBe([
        'names' => ['first_name' => 'Ada', 'last_name' => "O'Hara"],
        'email' => 'ada@analytical-engine.dev',
        'subject' => 'Engine',
        'website' => '',
        'message' => 'a \\ b',
        'seats' => '',
        'topic' => 'sales',
        'days' => ['mon', 'fri'],
        'size' => 's',
        'extras' => ['logo'],
        'day' => '25/12/2026',
        'meeting' => '',
        'campaign' => 'spring',
        'page_id' => '',
        'terms' => 'on',
        'privacy' => '',
        'heard' => '',
        'vat' => '',
        'email_repeat' => '',
    ])->and($source->submittedTokens)->toBe(['cf-turnstile-response' => 'tok'])
        ->and($source->submittedIp)->toBe('203.0.113.9')
        ->and($result->toArray())->toBe(['status' => 'sent', 'message' => 'Thank you We got it.', 'errors' => []])
        ->and($result->spam)->toBeFalse();
});

it('sends one value where a list is needed, and the first of a list where one value is', function () {
    $source = ffsource(['1' => ffForm([ffEl('input_checkbox', 'many'), ffEl('input_checkbox', 'none'), ffEl('input_text', 'one'), ffEl('input_date', 'day', ['date_format' => 'd.m.Y'])])]);
    (new FluentAdapter($source))->submit('1', ['many' => 'a', 'none' => '', 'one' => ['x', 'y'], 'day' => '2026-02-31'], []);

    // No such day: as it came, for Fluent Forms to refuse.
    expect($source->submitted)->toBe(['many' => ['a'], 'none' => [], 'one' => 'x', 'day' => '2026-02-31']);
});

it('maps field errors, inputs of a Name included, to bridge field ids', function () {
    $source = ffsource(['4' => ffForm()]);
    $source->result = ['errors' => [
        'names[first_name]' => ['required' => 'This field is required'],
        'email' => ['required' => 'This field is required', 'email' => 'Not an email'],
        'topic' => ['The given data was <b>invalid</b>'],
        'extras' => [],
        'size' => 'Choose one',
    ], 'limited' => false, 'message' => '', 'spam' => false];
    $result = (new FluentAdapter($source))->submit('4', [], []);

    expect($result->status)->toBe('invalid')
        ->and($result->errors)->toBe([
            'names.first_name' => 'This field is required',
            'email' => 'This field is required',
            'topic' => 'The given data was invalid',
            // Its message was emptied in Fluent Forms.
            'extras' => 'Some fields are not valid. Please check them and send again.',
            'size' => 'Choose one',
        ]);
});

it('answers what is wrong with the whole form as an error, in Fluent Forms own words', function (array $errors, string $message) {
    $source = ffsource(['4' => ffForm([ffEl('input_email', 'email'), ffEl('turnstile', 'cf-turnstile-response')])]);
    $source->result = ['errors' => $errors, 'limited' => false, 'message' => '', 'spam' => false];

    expect((new FluentAdapter($source))->submit('4', [], [])->toArray())->toBe(['status' => 'error', 'message' => $message, 'errors' => []]);
})->with([
    'closed form' => [['restricted' => ['This form is closed.']], 'This form is closed.'],
    // Its "field" is the captcha: nothing the visitor could correct there.
    'captcha' => [['cf-turnstile-response' => ['Turnstile verification failed.']], 'Turnstile verification failed.'],
    'no words' => [['restricted' => []], 'The form could not be sent.'],
]);

it('tells a visitor who sends too often to wait', function () {
    $source = ffsource(['4' => ffForm()]);
    $source->result = ['errors' => ['restricted' => ['Too Many Requests.']], 'limited' => true, 'message' => '', 'spam' => false];
    $adapter = new FluentAdapter($source);
    $result = $adapter->submit('4', [], []);
    $source->result['errors'] = ['restricted' => []];

    expect([$result->status, $result->httpStatus(), $result->message])->toBe(['rate_limited', 429, 'Too Many Requests.'])
        ->and($adapter->submit('4', [], [])->message)->toBe('Too many submissions. Try again in a few minutes.');
});

it('passes Turnstile and the nonce through', function () {
    $source = ffsource(['4' => ffForm()]);
    $adapter = new FluentAdapter($source);
    $plain = $adapter->renderExtras('4');
    $source->siteKey = '0xSITE';
    $source->hidden = [FluentAdapter::NONCE_FIELD => 'n'];
    $on = $adapter->renderExtras('4');

    expect([$plain->captcha, $plain->hidden])->toBe([null, []])
        ->and([$on->captcha?->siteKey, $on->captcha?->responseField])->toBe(['0xSITE', 'cf-turnstile-response'])
        ->and($on->hidden)->toBe(['_bfforms_fluent_nonce' => 'n'])
        ->and($adapter->tokenFields())->toBe(['_bfforms_fluent_nonce', 'cf-turnstile-response', 'h-captcha-response', 'g-recaptcha-response']);
});

it('gives its button the site\'s look in embed mode, and leaves it alone in its own', function () {
    $source = ffsource(['4' => ffForm()]);
    $source->markup = '<form class="ff_btn_style"><button type="submit" class="ff-btn ff_btn_style big">Send</button></form>';
    $catalog = new FormCatalog((new AdapterRegistry())->add(new FluentAdapter($source)));

    expect($catalog->embed('fluentform', '4', [])['html'])->toContain('class="ff_btn_style"', 'class="ff-btn ff_btn_no_style big uk-button uk-button-primary"')
        ->and($catalog->embed('fluentform', '4')['html'])->toBe($source->markup);
});

it('points the embed script at the confirmation', function () {
    expect((new FluentAdapter(ffsource([])))->embedHints()->toArray())
        ->toBe(['response' => 'ff-message-success', 'tip' => 'text-danger', 'ok' => [], 'fail' => [], 'sentEvent' => '', 'failEvents' => []]);
});

it('throws FormNotFound for an unknown form', function () {
    $adapter = new FluentAdapter(ffsource(['4' => ffForm()]));

    expect(fn() => $adapter->getSchema('9'))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->submit('9', [], []))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->embedMarkup('9'))->toThrow(FormNotFound::class)
        ->and(fn() => $adapter->renderExtras('9'))->toThrow(FormNotFound::class);
});
