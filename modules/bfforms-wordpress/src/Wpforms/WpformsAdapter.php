<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Wpforms;

use Bfforms\Adapter\AdapterInterface;
use Bfforms\Adapter\FormNotFound;
use Bfforms\Adapter\FormRef;
use Bfforms\Embed\EmbedHints;
use Bfforms\Schema\Choice;
use Bfforms\Schema\Field;
use Bfforms\Schema\FormSchema;
use Bfforms\Submit\Captcha;
use Bfforms\Submit\RenderExtras;
use Bfforms\Submit\SubmitResult;
use Bfforms\Submit\UploadedFile;

/**
 * WPForms (Lite or Pro) → normalised schema, and submission through WPForms_Process::process().
 * Read from WPForms 2.0.5.3.
 *
 * Field ids are WPForms': "5" for a simple field, "1.first" / "1.last" for the inputs of a
 * Name field. WPForms posts `wpforms[fields][<id>]`; submit() rebuilds that array.
 */
final class WpformsAdapter implements AdapterInterface
{
    /** Hidden bridge field carrying the nonce WPForms checks for logged-in users. */
    public const NONCE_FIELD = '_wpforms_nonce';

    /** WPForms field types the bridge renders, mapped to bridge field types. */
    private const TYPE_MAP = [
        'text' => 'text',
        'textarea' => 'textarea',
        'email' => 'email',
        'phone' => 'tel',
        'url' => 'url',
        'number' => 'number',
        'number-slider' => 'number',
        'select' => 'select',
        'radio' => 'radio',
        'checkbox' => 'checkbox',
        'gdpr-checkbox' => 'consent',
        'hidden' => 'hidden',
        'date-time' => 'date',
        'name' => 'name',
        'file-upload' => 'file',
    ];

    /** Fields with no input (layout or display only). */
    private const IGNORED = ['html', 'divider', 'content', 'entry-preview', 'internal-information'];

    /** Why a type cannot be bridged; anything else not mapped gets a generic reason. */
    private const UNSUPPORTED_REASONS = [
        'camera' => 'Camera fields are rendered by WPForms; use embed mode.',
        'pagebreak' => 'Multi-page forms arrive in a later version.',
        'address' => 'Address fields (country and state lists) arrive in a later version.',
        'captcha' => 'The WPForms custom captcha is rendered by WPForms; use embed mode.',
        'repeater' => 'Repeaters are not supported.',
        'layout' => 'Layout fields are not supported yet.',
        'password' => 'Password fields are not supported.',
        'richtext' => 'Rich text fields are not supported.',
        'signature' => 'Signatures are not supported.',
    ];

    /** Name inputs per WPForms name format. */
    private const NAME_PARTS = [
        'first-last' => ['first' => 'First', 'last' => 'Last'],
        'first-middle-last' => ['first' => 'First', 'middle' => 'Middle', 'last' => 'Last'],
    ];

    private const INVALID = 'Form has not been submitted, please see the errors below.';

    public function __construct(private readonly WpformsSource $source) {}

    public function id(): string
    {
        return 'wpforms';
    }

    public function title(): string
    {
        return 'WPForms';
    }

    public function available(): bool
    {
        return $this->source->active();
    }

    public function listForms(): array
    {
        return array_map(
            static fn(array $f): FormRef => new FormRef($f['id'], $f['title'] !== '' ? $f['title'] : '#' . $f['id']),
            $this->source->forms(),
        );
    }

    public function embedMarkup(string $formId): string
    {
        return $this->source->html($formId) ?? throw FormNotFound::for($this->id(), $formId);
    }

    /**
     * WPForms has no form state classes: after an AJAX submit it shows field errors in place
     * and replaces the form with its confirmation. With no states declared, the embed script
     * reads the confirmation's presence as success.
     */
    public function embedHints(): EmbedHints
    {
        return new EmbedHints(
            response: $this->source->confirmationClass(),
            tip: 'wpforms-error',
        );
    }

    public function renderExtras(string $formId): RenderExtras
    {
        $form = $this->form($formId);
        $captcha = $this->captcha($form);

        return new RenderExtras(
            $this->source->hiddenFields($formId),
            $captcha !== null ? new Captcha(Captcha::TURNSTILE, $captcha['siteKey'], WpWpformsSource::CAPTCHA_KEYS['turnstile']) : null,
        );
    }

    public function tokenFields(): array
    {
        return [self::NONCE_FIELD, ...array_values(WpWpformsSource::CAPTCHA_KEYS)];
    }

    public function getSchema(string $formId): FormSchema
    {
        $form = $this->form($formId);
        $fields = [];
        foreach ($form['fields'] as $wf) {
            foreach ($this->fields($wf) as $field) {
                $fields[$field->id] ??= $field;
            }
        }

        return new FormSchema($this->id(), $formId, $form['title'], array_values($fields));
    }

    public function submit(string $formId, array $values, array $tokens, array $files = []): SubmitResult
    {
        $form = $this->form($formId);
        // A classic upload field reads $_FILES['wpforms_<form id>_<field id>']; a modern one,
        // the files its async uploader staged, listed in $_POST under the same key.
        $modernIds = [];
        foreach ($form['fields'] as $wf) {
            if (self::str($wf, 'type') === 'file-upload' && self::str($wf, 'style') === 'modern') {
                $modernIds[self::str($wf, 'id')] = true;
            }
        }
        $uploads = [];
        $modern = [];
        foreach ($files as $id => $list) {
            $key = sprintf('wpforms_%d_%s', (int) $formId, $id);
            if ($list === []) {
                continue;
            }
            if (isset($modernIds[(string) $id])) {
                // Its asynchronous uploader reports these; WPForms never sees them in a submission.
                $problem = UploadedFile::problem($list);
                if ($problem !== '') {
                    return SubmitResult::invalid(self::INVALID, [(string) $id => $problem]);
                }
                $modern[$key] = array_map(static fn(UploadedFile $f): array => $f->toPhp(), $list);
            } else {
                $uploads[$key] = $list[0]->toPhp();
            }
        }
        $result = $this->source->submit($formId, self::entryFields($form['fields'], $values), $tokens, $uploads, $modern)
            ?? throw FormNotFound::for($this->id(), $formId);

        $errors = $result['errors'];
        $fieldErrors = self::errors($errors, $form['fields']);
        $header = self::text(self::str($errors, 'header') ?: self::str($errors, 'footer') ?: self::str($errors, 'footer_styled'));

        if ($fieldErrors !== []) {
            return SubmitResult::invalid($header !== '' ? $header : self::INVALID, $fieldErrors);
        }
        if ($errors !== []) {
            // Form-level only: spam verdicts, captcha, security (nonce) — WPForms' own message.
            return SubmitResult::error($header !== '' ? $header : 'The form could not be sent.');
        }

        // A redirect confirmation (turned into an empty message) gives the element's own message.
        return SubmitResult::sent(self::text($result['confirmation']), spam: $result['spam']);
    }

    /** @return array{title: string, fields: list<array<string, mixed>>, settings: array<string, mixed>} */
    private function form(string $formId): array
    {
        return $this->source->form($formId) ?? throw FormNotFound::for($this->id(), $formId);
    }

    /**
     * The site's Turnstile, when this form has its captcha on. Other providers are not passed
     * through: WPForms then rejects the submission with its own captcha message.
     *
     * @param array{settings: array<string, mixed>} $form
     * @return array{provider: string, siteKey: string}|null
     */
    private function captcha(array $form): ?array
    {
        if ((string) ($form['settings']['recaptcha'] ?? '') !== '1') {
            return null;
        }
        $captcha = $this->source->captcha();

        return $captcha !== null && $captcha['provider'] === 'turnstile' ? $captcha : null;
    }

    /**
     * One WPForms field → zero or more bridge fields (a Name field gives one per input).
     *
     * @param array<string, mixed> $wf
     * @return list<Field>
     */
    private function fields(array $wf): array
    {
        $type = self::str($wf, 'type');
        $id = self::str($wf, 'id');
        $label = trim(strip_tags(self::str($wf, 'label')));
        $required = self::str($wf, 'required') === '1';
        if ($id === '' || in_array($type, self::IGNORED, true)) {
            return [];
        }
        $unsupported = fn(string $reason): array => [new Field(id: $id, type: Field::UNSUPPORTED, label: $label ?: $id, required: $required, unsupportedReason: $reason)];

        if (!isset(self::TYPE_MAP[$type])) {
            return $unsupported(self::UNSUPPORTED_REASONS[$type] ?? sprintf('The WPForms field type "%s" is not supported.', $type));
        }
        if (in_array($type, ['select', 'radio', 'checkbox'], true) && !in_array(self::str($wf, 'dynamic_choices'), ['', '0'], true)) {
            return $unsupported('Choices filled from posts or terms are not supported yet.');
        }
        if ($type === 'email' && self::str($wf, 'confirmation') === '1') {
            return $unsupported('Email fields with a confirmation input are not supported yet.');
        }
        if ($type === 'radio' && array_filter(self::rawChoices($wf), static fn(array $c): bool => !empty($c['other'])) !== []) {
            return $unsupported('Radio buttons with an "Other" choice are not supported yet.');
        }
        if ($type === 'date-time' && (self::str($wf, 'format') !== 'date' || !in_array(self::str($wf, 'date_type'), ['', 'datepicker'], true))) {
            return $unsupported('Only date pickers (date only) are supported; time and drop-downs arrive later.');
        }
        if ($type === 'name' && self::str($wf, 'format') !== 'simple' && !isset(self::NAME_PARTS[self::str($wf, 'format')])) {
            return $unsupported('This Name format is not supported.');
        }

        $placeholder = self::str($wf, 'placeholder');
        // Smart tags ({user_email}…) are WPForms-side; a static default is all the bridge can show.
        $default = str_contains(self::str($wf, 'default_value'), '{') ? '' : self::str($wf, 'default_value');
        $maxLength = self::str($wf, 'limit_enabled') === '1' && self::str($wf, 'limit_mode') !== 'words' && (int) self::str($wf, 'limit_count') > 0
            ? (int) self::str($wf, 'limit_count')
            : null;

        return match ($type) {
            'name' => $this->nameFields($id, $label, $required, $wf),
            'select', 'radio', 'checkbox' => [new Field(
                id: $id,
                type: self::TYPE_MAP[$type],
                label: $label,
                required: $required,
                choices: self::choices($wf),
                multiple: $type === 'checkbox' || ($type === 'select' && self::str($wf, 'multiple') === '1'),
                placeholder: $type === 'select' ? $placeholder : '',
            )],
            'gdpr-checkbox' => [new Field(id: $id, type: 'consent', label: self::choices($wf)[0]->label ?? $label, required: $required)],
            'hidden' => [new Field(id: $id, type: 'hidden', label: $label, default: $default)],
            'file-upload' => [new Field(
                id: $id,
                type: 'file',
                label: $label,
                required: $required,
                // "pdf, PNG" → [".pdf", ".png"]; empty = any type WordPress itself allows.
                accept: array_values(array_unique(array_map(
                    static fn(string $e): string => '.' . ltrim(strtolower(trim($e)), '.'),
                    array_filter(explode(',', self::str($wf, 'extensions')), static fn(string $e): bool => trim($e) !== ''),
                ))),
                // WPForms stores the limit in MB ("2", "2MB"); empty means WordPress' own limit.
                maxBytes: (float) preg_replace('/[^0-9.]/', '', self::str($wf, 'max_size')) > 0
                    ? (int) round((float) preg_replace('/[^0-9.]/', '', self::str($wf, 'max_size')) * 1024 * 1024)
                    : null,
                // "modern" takes up to max_file_number files (WPForms: empty or < 1 = 1, at most 100).
                multiple: self::modernMax($wf) > 1,
                maxFiles: self::modernMax($wf) > 1 ? self::modernMax($wf) : null,
            )],
            'number-slider' => [new Field(
                id: $id,
                type: 'number',
                label: $label,
                required: $required,
                default: $default,
                min: is_numeric($wf['min'] ?? null) ? (string) $wf['min'] : null,
                max: is_numeric($wf['max'] ?? null) ? (string) $wf['max'] : null,
            )],
            default => [new Field(
                id: $id,
                type: self::TYPE_MAP[$type],
                label: $label,
                required: $required,
                placeholder: $placeholder,
                default: $type === 'date-time' ? '' : $default,
                maxLength: in_array($type, ['text', 'textarea'], true) ? $maxLength : null,
            )],
        };
    }

    /**
     * @param array<string, mixed> $wf
     * @return list<Field>
     */
    private function nameFields(string $id, string $label, bool $required, array $wf): array
    {
        $format = self::str($wf, 'format');
        if ($format === 'simple') {
            return [new Field(id: $id, type: 'text', label: $label, required: $required, placeholder: self::str($wf, 'simple_placeholder'))];
        }
        $fields = [];
        foreach (self::NAME_PARTS[$format] as $part => $sub) {
            $fields[] = new Field(
                id: $id . '.' . $part,
                type: 'text',
                label: sprintf('%s — %s', $label, $sub),
                // WPForms requires first and last; the middle name is always optional.
                required: $required && $part !== 'middle',
                placeholder: self::str($wf, $part . '_placeholder'),
            );
        }

        return $fields;
    }

    /**
     * Bridge values → wpforms[fields], the way WPForms' own markup posts them. Every field the
     * markup has is sent, empty when not filled: WPForms validates some inputs only when the
     * key is present (Name's first/last).
     *
     * @param list<array<string, mixed>> $wfFields
     * @param array<string, string|list<string>> $values
     * @return array<string, mixed>
     */
    private static function entryFields(array $wfFields, array $values): array
    {
        $out = [];
        foreach ($wfFields as $wf) {
            $id = self::str($wf, 'id');
            $type = self::str($wf, 'type');
            if ($id === '' || !isset(self::TYPE_MAP[$type])) {
                continue;
            }
            $one = static function (string $key) use ($values): string {
                $v = $values[$key] ?? '';

                return is_array($v) ? ($v[0] ?? '') : $v;
            };
            if ($type === 'file-upload') {
                // Files go through $_FILES, not the entry.
                continue;
            }
            $out[$id] = match ($type) {
                'name' => isset(self::NAME_PARTS[self::str($wf, 'format')])
                    ? array_map(static fn(string $part): string => $one($id . '.' . $part), array_combine(array_keys(self::NAME_PARTS[self::str($wf, 'format')]), array_keys(self::NAME_PARTS[self::str($wf, 'format')])))
                    : $one($id),
                'checkbox' => self::many($values[$id] ?? []),
                'select' => self::str($wf, 'multiple') === '1' ? self::many($values[$id] ?? []) : $one($id),
                // The markup posts the checked box's value (its label) as a one-item list, and
                // nothing when unchecked: WPForms reads that as '' (a list would raise a warning).
                'gdpr-checkbox' => in_array($one($id), ['1', 'on', 'yes', 'true'], true) ? [self::choices($wf)[0]->value ?? '1'] : '',
                'date-time' => ['date' => self::date($one($id), self::str($wf, 'date_format') ?: 'm/d/Y')],
                default => $one($id),
            };
        }

        return $out;
    }

    /**
     * WPForms keys errors by field id: a string, or a list keyed by input (Name: first/last;
     * Date: date). Form-level keys (header, footer…) are not field errors.
     *
     * @param array<int|string, mixed> $errors
     * @param list<array<string, mixed>> $wfFields
     * @return array<string, string>
     */
    private static function errors(array $errors, array $wfFields): array
    {
        $out = [];
        foreach ($wfFields as $wf) {
            $id = self::str($wf, 'id');
            $error = $errors[$id] ?? null;
            if (is_string($error)) {
                $out[$id] = self::text($error);
            } elseif (is_array($error)) {
                foreach ($error as $part => $message) {
                    if (!is_string($message)) {
                        continue;
                    }
                    $target = self::str($wf, 'type') === 'name' && isset(self::NAME_PARTS[self::str($wf, 'format')][$part]) ? $id . '.' . $part : $id;
                    $out[$target] ??= self::text($message);
                }
            }
        }

        return $out;
    }

    /**
     * @param string|list<string> $value
     * @return list<string>
     */
    private static function many(string|array $value): array
    {
        return is_array($value) ? $value : ($value === '' ? [] : [$value]);
    }

    /** Y-m-d (the native date input) → the field's PHP date format; anything else as is, for WPForms to judge. */
    private static function date(string $value, string $format): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date->format($format) : $value;
    }

    /**
     * Choices as WPForms' markup posts them: the label, or the value when "show values" is on.
     *
     * @param array<string, mixed> $wf
     * @return list<Choice>
     */
    private static function choices(array $wf): array
    {
        $raw = self::rawChoices($wf);
        $showValues = isset($wf['show_values']) && self::str($wf, 'show_values') !== '0';
        $choices = [];
        foreach ($raw as $key => $c) {
            $label = trim(strip_tags(self::str($c, 'label')));
            $value = $showValues ? self::str($c, 'value') : self::str($c, 'label');
            if ($value === '') {
                $value = count($raw) === 1 ? 'Checked' : 'Choice ' . $key;
            }
            $choices[] = new Choice($label !== '' ? $label : $value, $value, self::str($c, 'default') === '1');
        }

        return $choices;
    }

    /**
     * @param array<string, mixed> $wf
     * @return array<int|string, array<string, mixed>>
     */
    private static function rawChoices(array $wf): array
    {
        return is_array($wf['choices'] ?? null) ? array_filter($wf['choices'], 'is_array') : [];
    }

    /** WPForms messages and confirmations are HTML: the bridge shows text. */
    private static function text(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * How many files a "modern" upload field takes (0 for a classic one), as WPForms counts it.
     *
     * @param array<string, mixed> $wf
     */
    private static function modernMax(array $wf): int
    {
        if (self::str($wf, 'style') !== 'modern') {
            return 0;
        }
        $max = (int) self::str($wf, 'max_file_number');

        return max(1, min(100, $max));
    }

    /** @param array<mixed> $a */
    private static function str(array $a, string $key): string
    {
        $v = $a[$key] ?? '';

        return is_scalar($v) ? (string) $v : '';
    }
}
