<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Cf7;

use Bfforms\Value;

/**
 * The mail of a Contact Form 7 form this plugin created: CF7's default one, with a line for each field of
 * the form instead of the four tags of CF7's own example.
 *
 * It follows the fields on every save for as long as nobody else changed what it says: mark() is stored next to the
 * form at each write, and a mail that no longer matches its mark is a person's work, never touched again. Who sends
 * and gets it is for the person to set at any time: compose() leaves both alone, so mark() does not look at them.
 *
 * @phpstan-type MailField array{name: string, label: string, base: string, required: bool}
 */
final class Cf7Mail
{
    /** What this plugin writes, and a person can edit in CF7's Mail tab. */
    private const TEXTS = ['subject', 'body', 'additional_headers', 'attachments'];
    private const SWITCHES = ['use_html', 'exclude_blank'];

    /** The line above CF7's footer ("This is a notification that…"). */
    private const FOOTER = "-- \n";

    /** A field with one of these labels gives the mail its subject: the languages of this plugin. */
    private const SUBJECT = '/^(your )?(subject|onderwerp|sujet|objet|betreff|oggetto|assunto|asunto)$/iu';

    /**
     * $base with the subject, body, Reply-To and attachments of these fields. Sender, recipient and footer
     * stay as they are in $base: CF7's default mail for a new form, else the form's own.
     *
     * @param array<string, mixed> $base
     * @param list<MailField> $fields in form order
     * @return array<string, mixed>
     */
    public static function compose(array $base, array $fields, string $title): array
    {
        $fields = array_values(array_filter($fields, self::isAnswer(...)));
        $subject = null;
        $reply = null;
        $lines = [];
        $files = [];
        foreach ($fields as $field) {
            $tags = implode(' ', array_map(static fn(string $name): string => "[{$name}]", self::names($field)));
            $label = self::line($field['label']);
            if (in_array($field['base'], ['text', 'select', 'radio'], true) && preg_match(self::SUBJECT, rtrim($label, ' :*'))) {
                $subject ??= $tags;
            }
            if ($field['base'] === 'email' && ($reply === null || (!$reply['required'] && $field['required']))) {
                $reply = $field;
            }
            if ($field['base'] === 'file') {
                $files[] = $tags;
            }
            // CF7 prints an acceptance as "Consented: <its text>".
            $label = $field['base'] === 'acceptance' ? '' : ($label !== '' ? $label : $field['name']);
            if ($label !== '' && !preg_match('/[:?!.…]$/u', $label)) {
                $label .= ':';
            }
            $lines[] = $field['base'] === 'textarea' ? "\n{$label}\n{$tags}\n" : ltrim("{$label} {$tags}");
        }
        $body = trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));
        $footer = self::footer(Value::text($base['body'] ?? ''));
        $headers = array_filter(
            explode("\n", self::lines($base['additional_headers'] ?? '')),
            static fn(string $line): bool => $line !== '' && stripos($line, 'Reply-To:') !== 0,
        );
        if ($reply !== null) {
            $headers[] = "Reply-To: [{$reply['name']}]";
        }

        return [
            'subject' => '[_site_title] "' . ($subject ?? self::line($title)) . '"',
            'body' => $body . ($body !== '' && $footer !== '' ? "\n\n" : '') . $footer,
            'additional_headers' => implode("\n", $headers),
            'attachments' => implode("\n", $files),
            'use_html' => false,
        ] + $base;
    }

    /**
     * Fingerprint of a stored mail, without its sender and recipient. What CF7 changes by itself when somebody saves
     * the form without touching the mail (line ends, `&` for a user without `unfiltered_html`) does not count.
     *
     * @param array<string, mixed> $mail
     */
    public static function mark(array $mail): string
    {
        $parts = array_map(static fn(string $key): string => html_entity_decode(self::lines($mail[$key] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), self::TEXTS);
        foreach (self::SWITCHES as $key) {
            $parts[] = empty($mail[$key]) ? '0' : '1';
        }

        return hash('sha256', implode("\0", $parts));
    }

    /**
     * Fields whose answer the mail never mentions.
     *
     * @param list<MailField> $fields
     * @param string $mail every text of the mail, in one
     * @return list<MailField>
     */
    public static function missing(array $fields, string $mail): array
    {
        preg_match_all('/\[(?:_raw_|_format_)?([A-Za-z][-0-9A-Za-z:._]*)/', $mail, $m);

        return array_values(array_filter($fields, static fn(array $field): bool => self::isAnswer($field) && array_intersect(self::names($field), $m[1]) === []));
    }

    /**
     * What the person who designs the form reads about those fields.
     *
     * @param non-empty-list<MailField> $missing
     */
    public static function notice(array $missing): string
    {
        $labels = array_map(static fn(array $f): string => $f['label'] !== '' ? $f['label'] : $f['name'], $missing);
        $tags = array_map(static fn(array $f): string => '[' . implode('] [', self::names($f)) . ']', $missing);
        $files = array_filter($missing, static fn(array $f): bool => $f['base'] === 'file') !== [];

        return sprintf(
            'The e-mail you get from this form will not have the answers to: %s. To add them, open Contact in the WordPress menu, then this form, then its Mail tab, and write %s in the message where you want each answer.%s',
            implode(', ', $labels),
            implode(', ', $tags),
            $files ? ' To get an uploaded file itself, write its tag in the "File attachments" box too.' : '',
        );
    }

    /**
     * A required consent says the same in every mail, so it is left out; an optional one is an answer.
     *
     * @param MailField $field
     */
    private static function isAnswer(array $field): bool
    {
        return $field['base'] !== 'acceptance' || !$field['required'];
    }

    /**
     * @param MailField $field
     * @return non-empty-list<string> its tag names: two for a Name (first and last)
     */
    private static function names(array $field): array
    {
        return $field['base'] === 'name' ? [$field['name'] . Cf7FormWriter::NAME_PARTS[0], $field['name'] . Cf7FormWriter::NAME_PARTS[1]] : [$field['name']];
    }

    private static function footer(string $body): string
    {
        $body = "\n" . self::lines($body);
        $at = strrpos($body, "\n" . self::FOOTER);

        return $at === false ? '' : substr($body, $at + 1);
    }

    /**
     * Text of the design as one plain line: no HTML and no brackets, which CF7 would read as a tag. Not strip_tags():
     * it takes "<18" for the start of a tag and drops the rest.
     */
    private static function line(string $text): string
    {
        $text = (string) preg_replace('~</?[a-z][^<>]*>~i', '', $text);

        return trim((string) preg_replace('/\s+/u', ' ', strtr($text, ['[' => '(', ']' => ')'])));
    }

    private static function lines(mixed $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", Value::text($text)));
    }
}
