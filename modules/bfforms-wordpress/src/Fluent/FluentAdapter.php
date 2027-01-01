<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Fluent;

use Bfforms\Adapter\AdapterInterface;
use Bfforms\Adapter\FormNotFound;
use Bfforms\Adapter\FormRef;
use Bfforms\Embed\EmbedHints;
use Bfforms\I18n;
use Bfforms\Schema\Choice;
use Bfforms\Schema\Field;
use Bfforms\Schema\FormSchema;
use Bfforms\Submit\Captcha;
use Bfforms\Submit\RenderExtras;
use Bfforms\Submit\SubmitResult;
use Bfforms\Value;

/**
 * Fluent Forms (the free edition, 7.0 and newer) → normalised schema, and submission through its own
 * SubmissionHandlerService. Read from Fluent Forms 7.0.1.
 *
 * Field ids are Fluent Forms' names: "email" for a simple field, "names.first_name" for an input of a Name field, which
 * Fluent Forms posts as `names[first_name]`.
 */
final class FluentAdapter implements AdapterInterface
{
    /** Hidden bridge field carrying the nonce, on sites that make Fluent Forms check one. */
    public const NONCE_FIELD = '_bfforms_fluent_nonce';

    /** Where Fluent Forms reads each captcha's answer. */
    public const CAPTCHA_KEYS = ['cf-turnstile-response', 'h-captcha-response', 'g-recaptcha-response'];

    /** Elements the bridge renders, mapped to bridge field types. */
    public const TYPE_MAP = [
        'input_text' => 'text',
        'input_email' => 'email',
        'textarea' => 'textarea',
        'input_url' => 'url',
        'input_number' => 'number',
        'select' => 'select',
        'input_radio' => 'radio',
        'input_checkbox' => 'checkbox',
        'gdpr_agreement' => 'consent',
        'terms_and_condition' => 'consent',
        'input_hidden' => 'hidden',
        'input_date' => 'date',
        'input_name' => 'name',
    ];

    /** Elements with no input. The Turnstile widget is added by renderExtras(). */
    private const IGNORED = ['section_break', 'custom_html', 'shortcode', 'turnstile', 'button', 'custom_submit_button'];

    /** Why an element cannot be bridged; anything else not mapped gets a generic reason. */
    private const UNSUPPORTED_REASONS = [
        'phone' => 'Phone fields belong to Fluent Forms Pro, which is not supported yet; use a Text field or embed mode.',
        'input_file' => 'Uploads belong to Fluent Forms Pro, which is not supported yet; use embed mode.',
        'input_image' => 'Uploads belong to Fluent Forms Pro, which is not supported yet; use embed mode.',
        'form_step' => 'Forms with steps belong to Fluent Forms Pro, which is not supported yet; use embed mode.',
        'address' => 'Address fields (country lists) are not supported yet; use embed mode.',
        'select_country' => 'Country lists are not supported yet; use embed mode.',
        'recaptcha' => 'Google reCAPTCHA is not passed through: use Turnstile in Fluent Forms, or embed mode.',
        'hcaptcha' => 'hCaptcha is not passed through: use Turnstile in Fluent Forms, or embed mode.',
        'action_hook' => 'What an action hook prints is unknown to the bridge; use embed mode.',
        'input_password' => 'Password fields are not supported.',
        'repeater_field' => 'Repeaters are not supported.',
        'rich_text_input' => 'Rich text fields are not supported.',
    ];

    private const NAME_LABELS = ['first_name' => 'First', 'middle_name' => 'Middle', 'last_name' => 'Last'];

    public function __construct(private readonly FluentSource $source) {}

    public function id(): string
    {
        return 'fluentform';
    }

    public function title(): string
    {
        return 'Fluent Forms';
    }

    public function available(): bool
    {
        return FluentForm::usable($this->source->version());
    }

    public function listForms(): array
    {
        return array_map(
            static fn(array $f): FormRef => new FormRef($f['id'], $f['title'] !== '' ? $f['title'] : '#' . $f['id']),
            $this->available() ? $this->source->forms() : [],
        );
    }

    public function embedMarkup(string $formId): string
    {
        return ($this->available() ? $this->source->html($formId) : null) ?? throw FormNotFound::for($this->id(), $formId);
    }

    /**
     * Fluent Forms puts no state on its form: it writes errors next to the fields, and its confirmation after the form.
     * With no states declared, the embed script reads the confirmation's presence as success. Its button prints its
     * colour into the page, unless it has the class for "no style".
     */
    public function embedHints(): EmbedHints
    {
        return new EmbedHints(response: 'ff-message-success', tip: 'text-danger', plain: ['ff_btn_style' => 'ff_btn_no_style']);
    }

    public function renderExtras(string $formId): RenderExtras
    {
        $this->form($formId);
        $siteKey = $this->source->turnstile($formId);

        return new RenderExtras(
            $this->source->hiddenFields($formId),
            $siteKey !== null ? new Captcha(Captcha::TURNSTILE, $siteKey, 'cf-turnstile-response') : null,
        );
    }

    public function tokenFields(): array
    {
        return [self::NONCE_FIELD, ...self::CAPTCHA_KEYS];
    }

    public function getSchema(string $formId): FormSchema
    {
        $form = $this->form($formId);
        $fields = [];
        $whole = self::unsupportedForm($form);
        if ($whole !== '') {
            $fields['_form'] = new Field(id: '_form', type: Field::UNSUPPORTED, label: $form['title'], unsupportedReason: $whole);
        }
        foreach (FluentForm::flat($form['fields']) as $ff) {
            foreach (self::fields($ff) as $field) {
                $fields[$field->id] ??= $field;
            }
        }

        return new FormSchema($this->id(), $formId, $form['title'], array_values($fields));
    }

    public function submit(string $formId, array $values, array $tokens, array $files = [], string $clientIp = ''): SubmitResult
    {
        $form = $this->form($formId);
        if (self::unsupportedForm($form) !== '') {
            // Both answer the browser themselves and end PHP: the visitor would see no answer of this form.
            return SubmitResult::error(I18n::t('The form could not be sent.'));
        }
        $flat = FluentForm::flat($form['fields']);
        $result = $this->source->submit($formId, self::data($flat, $values), $tokens, $clientIp)
            ?? throw FormNotFound::for($this->id(), $formId);

        [$fieldErrors, $message] = self::errors($result['errors'], $flat);
        if ($result['limited']) {
            return SubmitResult::rateLimited($message !== '' ? $message : I18n::t('Too many submissions. Try again in a few minutes.'));
        }
        if ($fieldErrors !== []) {
            return SubmitResult::invalid(I18n::t('Some fields are not valid. Please check them and send again.'), $fieldErrors);
        }
        if ($result['errors'] !== []) {
            // Of the whole form: captcha, a closed form, a blocked country, spam. Fluent Forms' own words.
            return SubmitResult::error($message !== '' ? $message : I18n::t('The form could not be sent.'));
        }

        // A redirect has no message of its own, or an empty one: the element's message then.
        return SubmitResult::sent(FluentForm::text($result['message']), spam: $result['spam']);
    }

    /** @return array{title: string, fields: list<array<string, mixed>>, payment: bool, conversational: bool} */
    private function form(string $formId): array
    {
        return ($this->available() ? $this->source->form($formId) : null) ?? throw FormNotFound::for($this->id(), $formId);
    }

    /** @param array{payment: bool, conversational: bool} $form */
    private static function unsupportedForm(array $form): string
    {
        return match (true) {
            $form['payment'] => 'Forms with a payment are not supported; use embed mode.',
            $form['conversational'] => 'Conversational forms are not supported; use embed mode.',
            default => '',
        };
    }

    /**
     * One Fluent Forms element → zero or more bridge fields (a Name field gives one per input).
     *
     * @param array<string, mixed> $ff
     * @return list<Field>
     */
    private static function fields(array $ff): array
    {
        $element = FluentForm::element($ff);
        $name = FluentForm::name($ff);
        if (in_array($element, self::IGNORED, true) || self::isText($ff)) {
            return [];
        }
        $label = FluentForm::text(FluentForm::setting($ff, 'label')) ?: FluentForm::text(FluentForm::setting($ff, 'admin_field_label'));
        $required = FluentForm::required($ff);
        $id = $name !== '' ? $name : '_' . $element;
        $unsupported = static fn(string $reason): array => [new Field(id: $id, type: Field::UNSUPPORTED, label: $label ?: $id, required: $required, unsupportedReason: $reason)];

        if (!isset(self::TYPE_MAP[$element]) || $name === '') {
            return $unsupported(self::UNSUPPORTED_REASONS[$element] ?? sprintf('The Fluent Forms field type "%s" is not supported.', $element));
        }
        if (FluentForm::hasOther($ff)) {
            return $unsupported('Choices with an "Other" answer are not supported yet.');
        }
        if (FluentForm::grouped($ff)) {
            return $unsupported('Choices in groups are not supported yet.');
        }
        if ($element === 'input_date' && FluentForm::hasTime($ff)) {
            return $unsupported('Only dates are supported: choose a date format without a time in Fluent Forms.');
        }
        if ($element === 'input_number' && FluentForm::scriptedNumber($ff)) {
            return $unsupported('Numbers with a display format or a calculation need Fluent Forms\' own script; use embed mode.');
        }

        $value = FluentForm::attribute($ff, 'value');
        $placeholder = FluentForm::attribute($ff, 'placeholder');
        $limit = (int) FluentForm::attribute($ff, 'maxlength');
        $min = FluentForm::rule($ff, 'min');
        $max = FluentForm::rule($ff, 'max');

        return match ($element) {
            'input_name' => self::nameFields($name, $ff),
            'select', 'input_radio', 'input_checkbox' => [new Field(
                id: $name,
                type: self::TYPE_MAP[$element],
                label: $label,
                required: $required,
                choices: self::choices($ff),
                multiple: FluentForm::multiple($ff),
                placeholder: $element === 'select' ? FluentForm::setting($ff, 'placeholder') : '',
            )],
            'gdpr_agreement', 'terms_and_condition' => [new Field(id: $name, type: 'consent', label: FluentForm::text(FluentForm::setting($ff, 'tnc_html')) ?: $label, required: $required)],
            default => [new Field(
                id: $name,
                type: self::TYPE_MAP[$element],
                label: $label,
                required: $required,
                placeholder: $placeholder,
                default: FluentForm::isCode($value) || $element === 'input_date' ? '' : $value,
                maxLength: $limit > 0 && in_array($element, ['input_text', 'textarea'], true) ? $limit : null,
                min: $element === 'input_number' && is_numeric($min) ? (string) $min : null,
                max: $element === 'input_number' && is_numeric($max) ? (string) $max : null,
            )],
        };
    }

    /**
     * Terms shown without a tick box: a text, nothing to answer.
     *
     * @param array<string, mixed> $ff
     */
    private static function isText(array $ff): bool
    {
        return in_array(FluentForm::element($ff), FluentForm::CONSENT, true) && !FluentForm::yes(FluentForm::settings($ff)['has_checkbox'] ?? true);
    }

    /**
     * @param array<string, mixed> $ff
     * @return list<Field>
     */
    private static function nameFields(string $name, array $ff): array
    {
        $fields = [];
        foreach (FluentForm::nameParts($ff) as $part => $input) {
            $value = FluentForm::attribute($input, 'value');
            $fields[] = new Field(
                id: $name . '.' . $part,
                type: 'text',
                label: FluentForm::text(FluentForm::setting($input, 'label')) ?: self::NAME_LABELS[$part],
                required: FluentForm::required($input),
                placeholder: FluentForm::attribute($input, 'placeholder'),
                default: FluentForm::isCode($value) ? '' : $value,
            );
        }

        return $fields;
    }

    /**
     * Fluent Forms posts a choice's value, and refuses any other.
     *
     * @param array<string, mixed> $ff
     * @return list<Choice>
     */
    private static function choices(array $ff): array
    {
        $chosen = Value::map($ff['attributes'] ?? [])['value'] ?? '';
        $chosen = array_map(static fn(mixed $v): string => Value::text($v), is_array($chosen) ? $chosen : [$chosen]);
        $choices = [];
        foreach (FluentForm::choices($ff) as $c) {
            $value = Value::text($c['value'] ?? '');
            $choices[] = new Choice(FluentForm::text(Value::text($c['label'] ?? '')) ?: $value, $value, $value !== '' && in_array($value, $chosen, true));
        }

        return $choices;
    }

    /**
     * Bridge values → the data Fluent Forms' own form posts: every field it has, empty when not filled.
     *
     * @param list<array<string, mixed>> $flat
     * @param array<string, string|list<string>> $values
     * @return array<string, mixed>
     */
    private static function data(array $flat, array $values): array
    {
        $one = static function (string $id) use ($values): string {
            $v = $values[$id] ?? '';

            return is_array($v) ? ($v[0] ?? '') : $v;
        };
        $out = [];
        foreach ($flat as $ff) {
            $element = FluentForm::element($ff);
            $name = FluentForm::name($ff);
            if ($name === '' || !isset(self::TYPE_MAP[$element]) || self::isText($ff)) {
                continue;
            }
            if ($element === 'input_name') {
                $parts = array_keys(FluentForm::nameParts($ff));
                $out[$name] = array_combine($parts, array_map(static fn(string $part): string => $one($name . '.' . $part), $parts));
            } elseif (FluentForm::multiple($ff)) {
                $v = $values[$name] ?? [];
                $out[$name] = is_array($v) ? $v : ($v === '' ? [] : [$v]);
            } elseif (in_array($element, FluentForm::CONSENT, true)) {
                $out[$name] = in_array($one($name), ['1', 'on', 'yes', 'true'], true) ? 'on' : '';
            } elseif ($element === 'input_date') {
                $out[$name] = self::date($one($name), FluentForm::dateFormat($ff));
            } else {
                $out[$name] = $one($name);
            }
        }

        return $out;
    }

    /**
     * Fluent Forms keys errors by field name (`names[first_name]` for an input of a Name field), each with one message or
     * several by rule; any other key (`restricted`, a captcha's…) is about the whole form.
     *
     * @param array<mixed> $errors
     * @param list<array<string, mixed>> $flat
     * @return array{0: array<string, string>, 1: string} messages by bridge field id, message about the form
     */
    private static function errors(array $errors, array $flat): array
    {
        $elements = [];
        foreach ($flat as $ff) {
            if (FluentForm::name($ff) !== '') {
                $elements[FluentForm::name($ff)] = FluentForm::element($ff);
            }
        }
        $fields = [];
        $message = '';
        foreach ($errors as $key => $error) {
            $text = self::message($error);
            [$name, $part] = array_pad(explode('[', rtrim((string) $key, ']'), 2), 2, '');
            if (!isset($elements[$name]) || in_array($name, self::CAPTCHA_KEYS, true)) {
                $message = $message !== '' ? $message : $text;
                continue;
            }
            $id = $elements[$name] === 'input_name' && $part !== '' ? $name . '.' . $part : $name;
            $fields[$id] ??= $text !== '' ? $text : I18n::t('Some fields are not valid. Please check them and send again.');
        }

        return [$fields, $message];
    }

    /** The first text in an error, which is one message or a list of them by rule. */
    private static function message(mixed $error): string
    {
        foreach (is_array($error) ? $error : [] as $one) {
            $text = self::message($one);
            if ($text !== '') {
                return $text;
            }
        }

        return FluentForm::text(Value::text($error));
    }

    /** Y-m-d (the native date input) → the field's PHP date format; anything else as is, for Fluent Forms to judge. */
    private static function date(string $value, string $format): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date->format($format) : $value;
    }
}
