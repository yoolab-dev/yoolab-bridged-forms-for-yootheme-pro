<?php

declare(strict_types=1);

use Bfforms\WordPress\Cf7\Cf7FormWriter;
use Bfforms\WordPress\Cf7\Cf7Mail;

require_once __DIR__ . '/../Support/Cf7FormFake.php';

const CF7_FOOTER = "-- \nSent from ([_site_title] [_site_url]).";

/** Saves the design as the builder does, each time with a new writer (a new request). */
function cf7Save(object $cf7, string $formId, stdClass ...$fields): array
{
    return (new Cf7FormWriter($cf7))->sync($formId, 'Contact', cf7Fields(...$fields), 'key-1');
}

it('gives a new form a mail with its own fields', function () {
    $cf7 = fakeCf7();
    $result = cf7Save(
        $cf7,
        '',
        cf7Input('text', ['label' => 'Name', 'field_required' => true]),
        cf7Input('email', ['label' => 'E-mail', 'field_required' => true]),
        cf7Input('radio', ['label' => 'Do you have allergies?', 'field_choices_text' => "Yes\nNo"]),
        cf7Input('textarea', ['label' => 'Message']),
        cf7Input('name', ['label' => 'Second guest']),
        cf7Input('file', ['label' => 'Menu']),
        cf7Input('hidden', ['label' => 'Source', 'field_default' => 'landing']),
        cf7Input('consent', ['label' => 'I accept the terms', 'field_required' => true]),
        cf7Input('consent', ['label' => 'Send me news']),
    );

    expect($cf7->forms[1]['mail'])->toEqual([
        'subject' => '[_site_title] "Contact"',
        'body' => <<<'MAIL'
            Name: [your-name]
            E-mail: [e-mail]
            Do you have allergies? [do-you-have-allergies]

            Message:
            [message]

            Second guest: [second-guest-first] [second-guest-last]
            Menu: [menu]
            Source: [source]
            [send-me-news]


            MAIL . CF7_FOOTER,
        'additional_headers' => 'Reply-To: [e-mail]',
        'attachments' => '[menu]',
        'use_html' => false,
        'exclude_blank' => 0,
        // As Contact Form 7 set them.
        'sender' => '[_site_title] <wordpress@example.com>',
        'recipient' => '[_site_admin_email]',
    ])->and($result['notices'])->toBe([]);
});

it('keeps the mail in step while fields are added, renamed and removed', function () {
    $cf7 = fakeCf7();
    // What an autosave stores first: a field nobody has named yet.
    $name = cf7Input('text', ['label' => 'Field']);
    cf7Save($cf7, '', $name);
    expect($cf7->forms[1]['mail'])->toMatchArray(['body' => "Field: [field]\n\n" . CF7_FOOTER, 'additional_headers' => '', 'attachments' => '']);

    $name->props['label'] = 'Your name';
    $email = cf7Input('email', ['label' => 'E-mail']);
    $file = cf7Input('file', ['label' => 'Photo']);
    $result = cf7Save($cf7, '1', $name, $email, $file);
    expect($cf7->forms[1]['mail'])->toMatchArray([
        'body' => "Your name: [field]\nE-mail: [e-mail]\nPhoto: [photo]\n\n" . CF7_FOOTER,
        'additional_headers' => 'Reply-To: [e-mail]', 'attachments' => '[photo]',
    ])->and($result['notices'])->toBe([]);

    // Contact Form 7 keeps the tags of removed fields; no visitor fills them in any more.
    $result = cf7Save($cf7, '1', $name);
    expect($cf7->forms[1]['mail'])->toMatchArray(['body' => "Your name: [field]\n\n" . CF7_FOOTER, 'additional_headers' => '', 'attachments' => ''])
        ->and(array_column($result['unplaced'], 'id'))->toBe(['e-mail', 'photo'])
        ->and($result['notices'])->toBe([]);

    cf7Save($cf7, '1');
    expect($cf7->forms[1]['mail']['body'])->toBe(CF7_FOOTER);
    cf7Save($cf7, '1', $name);
    expect($cf7->forms[1]['mail']['body'])->toBe("Your name: [field]\n\n" . CF7_FOOTER);
});

it('never touches the mail again once a person edited it', function (string $part, string|bool $value) {
    $cf7 = fakeCf7();
    $name = cf7Input('text', ['label' => 'Name']);
    cf7Save($cf7, '', $name);
    $own = $cf7->forms[1]['mail'];
    $cf7->forms[1]['mail'][$part] = $value;
    $edited = $cf7->forms[1]['mail'];

    $phone = cf7Input('tel', ['label' => 'Phone']);
    $result = cf7Save($cf7, '1', $name, $phone);
    expect($cf7->forms[1]['mail'])->toBe($edited)
        ->and($cf7->forms[1]['form'])->toContain('[tel phone]')
        ->and($result['notices'])->toHaveCount(1)
        ->and($result['notices'][0])->toContain('will not have the answers to: Phone.');

    // For good, even if it reads as ours again later.
    $cf7->forms[1]['mail'] = $own;
    cf7Save($cf7, '1', $name, $phone);
    expect($cf7->forms[1]['mail'])->toBe($own);
})->with([
    'subject' => ['subject', 'New booking'],
    'body' => ['body', "Hello Ana,\n[your-name] wrote to you."],
    'HTML switched on' => ['use_html', true],
]);

it('goes on with the mail after a person changed only who sends or gets it', function (string $part) {
    $cf7 = fakeCf7();
    $city = cf7Input('text', ['label' => 'City']);
    cf7Save($cf7, '', $city);
    $cf7->forms[1]['mail'][$part] = 'Ana <ana@example.com>';

    $result = cf7Save($cf7, '1', $city, cf7Input('tel', ['label' => 'Phone']));

    expect($cf7->forms[1]['mail'])->toMatchArray([$part => 'Ana <ana@example.com>', 'body' => "City: [city]\nPhone: [phone]\n\n" . CF7_FOOTER])
        ->and($result['notices'])->toBe([]);
})->with(['recipient', 'sender']);

it('leaves the mail of a form from an older version, or an imported one, as it is', function () {
    $cf7 = fakeCf7();
    $mail = $cf7->defaultMail();
    $cf7->forms[7] = ['id' => 7, 'title' => 'Old', 'owner' => 'key-1', 'form' => '<label> Name [text name] </label>', 'mail' => $mail];

    $result = cf7Save($cf7, '7', cf7Input('text', ['label' => 'Name', 'field_id' => 'name']), cf7Input('name', ['label' => 'Guest']), cf7Input('file', ['label' => 'Photo']));

    expect($cf7->forms[7]['mail'])->toBe($mail)
        ->and($result['notices'])->toBe(['The e-mail you get from this form will not have the answers to: Name, Guest, Photo. To add them, open Contact in the WordPress menu, '
            . 'then this form, then its Mail tab, and write [name], [guest-first] [guest-last], [photo] in the message where you want each answer. '
            . 'To get an uploaded file itself, write its tag in the "File attachments" box too.']);
});

it('says nothing about a required consent, which reads the same in every mail', function () {
    $cf7 = fakeCf7();
    $cf7->forms[7] = ['id' => 7, 'title' => 'Old', 'owner' => 'key-1', 'form' => '', 'mail' => ['body' => '[your-name]']];

    $result = cf7Save($cf7, '7', cf7Input('text', ['label' => 'Name']), cf7Input('consent', ['label' => 'Terms', 'field_required' => true]));

    expect($result['notices'])->toBe([]);
});

/** @return array<string, mixed> */
function cf7Compose(array ...$fields): array
{
    return Cf7Mail::compose(fakeCf7()->defaultMail(), array_map(static fn(array $f): array => $f + ['base' => 'text', 'required' => false], $fields), "Bookings [2027]\nBcc: x@example.com");
}

it('answers to a required e-mail field first, to any other one next, else to nobody', function () {
    $optional = ['name' => 'a', 'label' => 'A', 'base' => 'email'];
    $required = ['name' => 'b', 'label' => 'B', 'base' => 'email', 'required' => true];

    expect(cf7Compose($optional, $required)['additional_headers'])->toBe('Reply-To: [b]')
        ->and(cf7Compose($optional)['additional_headers'])->toBe('Reply-To: [a]')
        // A text field called "E-mail" can hold anything.
        ->and(cf7Compose(['name' => 'e-mail', 'label' => 'E-mail'])['additional_headers'])->toBe('');
});

it('takes the subject from a subject field, else from the name of the form, on one line and without tags', function () {
    expect(cf7Compose(['name' => 'field-2', 'label' => 'Assunto:'])['subject'])->toBe('[_site_title] "[field-2]"')
        ->and(cf7Compose(['name' => 'x', 'label' => 'Subject', 'base' => 'textarea'])['subject'])->toBe('[_site_title] "Bookings (2027) Bcc: x@example.com"');
});

it('puts labels into the body as plain text', function () {
    expect(cf7Compose(['name' => 'a', 'label' => "Food & <b>drinks</b>\n[your-email]"], ['name' => 'b', 'label' => ''])['body'])
        ->toBe("Food & drinks (your-email): [a]\nb: [b]\n\n" . CF7_FOOTER);
});

it('keeps a "less than" in a label, which is no HTML', function () {
    expect(cf7Compose(['name' => 'a', 'label' => 'Age <18 or >65'], ['name' => 'b', 'label' => 'I <3 food'])['body'])
        ->toBe("Age <18 or >65: [a]\nI <3 food: [b]\n\n" . CF7_FOOTER);
});

it('keeps other header lines of the default mail, and works without its footer', function () {
    $base = ['body' => 'Changed by another plugin', 'additional_headers' => "Reply-To: [your-email]\r\nX-Site: 1"];
    $mail = Cf7Mail::compose($base, [['name' => 'a', 'label' => 'A', 'base' => 'email', 'required' => true]], 'T');

    expect($mail['body'])->toBe('A: [a]')->and($mail['additional_headers'])->toBe("X-Site: 1\nReply-To: [a]");
});

it('does not take what Contact Form 7 changes by itself for an edit', function () {
    $mail = cf7Compose(['name' => 'a', 'label' => 'Food & drinks'], ['name' => 'b', 'label' => 'B']);

    expect(Cf7Mail::mark(['body' => str_replace(["\n", '&'], ["\r\n", '&amp;'], $mail['body']), 'exclude_blank' => false] + $mail))->toBe(Cf7Mail::mark($mail))
        ->and(Cf7Mail::mark(['exclude_blank' => true] + $mail))->not->toBe(Cf7Mail::mark($mail));
});
