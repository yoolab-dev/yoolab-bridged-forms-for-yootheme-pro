<?php

declare(strict_types=1);

namespace Bfforms\Joomla\ConvertForms;

use Bfforms\Adapter\AdapterInterface;
use Bfforms\Adapter\FormNotFound;
use Bfforms\Adapter\FormRef;
use Bfforms\Embed\EmbedHints;
use Bfforms\I18n;
use Bfforms\Schema\Choice;
use Bfforms\Schema\Field;
use Bfforms\Schema\FormSchema;
use Bfforms\Submit\RenderExtras;
use Bfforms\Submit\SubmitResult;

/**
 * Convert Forms (Joomla) → normalised schema, and submission through its own submission model.
 * Read from Convert Forms 5.2.7 Free.
 *
 * Field ids are Convert Forms field names (it posts `cf[<name>]`). Convert Forms stops at the
 * first invalid field and reports "Label: message", so a failed submission maps to one field.
 */
final class ConvertFormsAdapter implements AdapterInterface
{
    /** Hidden bridge field carrying Joomla's form token when Convert Forms checks it. */
    public const TOKEN_FIELD = '_cf_token';

    /** Convert Forms field types the bridge renders, mapped to bridge field types. */
    private const TYPE_MAP = [
        'text' => 'text',
        'email' => 'email',
        'tel' => 'tel',
        'url' => 'url',
        'number' => 'number',
        'textarea' => 'textarea',
        'dropdown' => 'select',
        'radio' => 'radio',
        'checkbox' => 'checkbox',
        'hidden' => 'hidden',
    ];

    /** Fields with no input (layout or the submit button). */
    private const IGNORED = ['heading', 'html', 'divider', 'emptyspace', 'submit'];

    /** Why a type cannot be bridged; anything else not mapped gets a generic reason. */
    private const UNSUPPORTED_REASONS = [
        'fileupload' => 'File uploads arrive in a later version.',
        'editor' => 'Rich text editors are not supported.',
        'password' => 'Password fields are not supported.',
        'captcha' => 'Convert Forms captchas are rendered by Convert Forms; use embed mode.',
        'recaptchaaio' => 'Convert Forms captchas are rendered by Convert Forms; use embed mode.',
        'hcaptcha' => 'Convert Forms captchas are rendered by Convert Forms; use embed mode.',
        'turnstile' => 'Convert Forms captchas are rendered by Convert Forms; use embed mode.',
        'altcha' => 'Convert Forms captchas are rendered by Convert Forms; use embed mode.',
    ];

    public function __construct(private readonly ConvertFormsSource $source) {}

    public function id(): string
    {
        return 'convertforms';
    }

    public function title(): string
    {
        return 'Convert Forms';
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

    /** Read from Convert Forms 5.2.7 media/js/site.js: state classes and the events it emits. */
    public function embedHints(): EmbedHints
    {
        return new EmbedHints(
            response: 'cf-response',
            okStates: ['cf-success'],
            failStates: ['cf-error'],
            sentEvent: 'success',
            failEvents: ['error'],
        );
    }

    public function renderExtras(string $formId): RenderExtras
    {
        $this->form($formId);

        return new RenderExtras($this->source->hiddenFields($formId));
    }

    public function tokenFields(): array
    {
        return [self::TOKEN_FIELD];
    }

    public function getSchema(string $formId): FormSchema
    {
        $form = $this->form($formId);
        $fields = [];
        foreach ($form['fields'] as $cf) {
            $field = $this->field($cf);
            if ($field !== null) {
                $fields[$field->id] ??= $field;
            }
        }

        return new FormSchema($this->id(), $formId, $form['title'], array_values($fields));
    }

    public function submit(string $formId, array $values, array $tokens, array $files = [], string $clientIp = ''): SubmitResult
    {
        $form = $this->form($formId);
        $result = $this->source->submit($formId, self::entry($form['fields'], $values), $tokens)
            ?? throw FormNotFound::for($this->id(), $formId);

        if ($result['ok']) {
            return SubmitResult::sent(self::text($result['message']));
        }

        $message = self::text($result['error']);
        // "Label: message" from a field (required, invalid email…): pinned to that field.
        foreach ($form['fields'] as $cf) {
            $label = trim(strip_tags(self::str($cf, 'label')));
            $id = self::name($cf);
            if ($label !== '' && $id !== '' && isset(self::TYPE_MAP[self::str($cf, 'type')]) && str_starts_with($message, $label . ': ')) {
                return SubmitResult::invalid($message, [$id => substr($message, strlen($label) + 2)]);
            }
        }

        // Spam rules, CSRF, a missing form: Convert Forms' own message, form-level.
        return SubmitResult::error($message !== '' ? $message : I18n::t('The form could not be sent.'));
    }

    /** @return array{title: string, fields: list<array<string, mixed>>, params: array<string, mixed>} */
    private function form(string $formId): array
    {
        return $this->source->form($formId) ?? throw FormNotFound::for($this->id(), $formId);
    }

    /** @param array<string, mixed> $cf */
    private function field(array $cf): ?Field
    {
        $type = self::str($cf, 'type');
        $id = self::name($cf);
        $label = trim(strip_tags(self::str($cf, 'label')));
        // Convert Forms treats a field saved without the setting as required (its default is
        // on), except hidden fields.
        $required = self::str($cf, 'required', $type === 'hidden' ? '0' : '1') === '1';
        if ($id === '' || in_array($type, self::IGNORED, true)) {
            return null;
        }
        if (!isset(self::TYPE_MAP[$type])) {
            return new Field(
                id: $id,
                type: Field::UNSUPPORTED,
                label: $label ?: $id,
                required: $required,
                unsupportedReason: self::UNSUPPORTED_REASONS[$type] ?? sprintf('The Convert Forms field type "%s" is not supported.', $type),
            );
        }

        // Smart Tags ({user.email}…) are resolved by Convert Forms; a static default is all the bridge can show.
        $default = str_contains(self::str($cf, 'value'), '{') ? '' : self::str($cf, 'value');
        $choices = self::choices($cf);

        // A single checkbox is an acceptance box: the bridge's consent field.
        if ($type === 'checkbox' && count($choices) === 1) {
            return new Field(id: $id, type: 'consent', label: $choices[0]->label, required: $required);
        }

        return match ($type) {
            'dropdown', 'radio', 'checkbox' => new Field(
                id: $id,
                type: self::TYPE_MAP[$type],
                label: $label,
                required: $required,
                choices: $choices,
                multiple: $type === 'checkbox' || ($type === 'dropdown' && self::str($cf, 'multiple') === '1'),
                placeholder: $type === 'dropdown' ? self::str($cf, 'placeholder') : '',
            ),
            'hidden' => new Field(id: $id, type: 'hidden', label: $label, default: $default),
            'number' => new Field(
                id: $id,
                type: 'number',
                label: $label,
                required: $required,
                placeholder: self::str($cf, 'placeholder'),
                default: $default,
                min: is_numeric($cf['min'] ?? null) ? (string) $cf['min'] : null,
                max: is_numeric($cf['max'] ?? null) ? (string) $cf['max'] : null,
            ),
            default => new Field(
                id: $id,
                type: self::TYPE_MAP[$type],
                label: $label,
                required: $required,
                placeholder: self::str($cf, 'placeholder'),
                default: $default,
                minLength: in_array($type, ['text', 'textarea'], true) && (int) self::str($cf, 'minchars') > 0 ? (int) self::str($cf, 'minchars') : null,
                maxLength: in_array($type, ['text', 'textarea'], true) && (int) self::str($cf, 'maxchars') > 0 ? (int) self::str($cf, 'maxchars') : null,
            ),
        };
    }

    /**
     * Bridge values → cf[...], the way Convert Forms' markup posts them.
     *
     * @param list<array<string, mixed>> $cfFields
     * @param array<string, string|list<string>> $values
     * @return array<string, string|list<string>>
     */
    private static function entry(array $cfFields, array $values): array
    {
        $out = [];
        foreach ($cfFields as $cf) {
            $id = self::name($cf);
            $type = self::str($cf, 'type');
            if ($id === '' || !isset(self::TYPE_MAP[$type]) || !array_key_exists($id, $values)) {
                continue;
            }
            $value = $values[$id];
            $choices = self::choices($cf);
            if ($type === 'checkbox' && count($choices) === 1) {
                // Consent: the bridge posts "1" (a Checkboxes element: the value); Convert Forms
                // expects the box's own value.
                $out[$id] = in_array(is_array($value) ? ($value[0] ?? '') : $value, ['1', 'on', 'yes', 'true', $choices[0]->value], true) ? [$choices[0]->value] : [];
            } elseif ($type === 'checkbox' || ($type === 'dropdown' && self::str($cf, 'multiple') === '1')) {
                $out[$id] = is_array($value) ? $value : ($value === '' ? [] : [$value]);
            } else {
                $out[$id] = is_array($value) ? ($value[0] ?? '') : $value;
            }
        }

        return $out;
    }

    /**
     * The posted name: the field's name, or Convert Forms' fallback "<type>_<key>".
     *
     * @param array<string, mixed> $cf
     */
    private static function name(array $cf): string
    {
        $name = self::str($cf, 'name');

        return $name !== '' ? $name : (self::str($cf, 'key') !== '' ? self::str($cf, 'type') . '_' . self::str($cf, 'key') : '');
    }

    /**
     * Choices as Convert Forms posts them: the value, or the label (tags stripped) when empty.
     *
     * @param array<string, mixed> $cf
     * @return list<Choice>
     */
    private static function choices(array $cf): array
    {
        $raw = is_array($cf['choices'] ?? null) && is_array($cf['choices']['choices'] ?? null) ? $cf['choices']['choices'] : [];
        $choices = [];
        foreach ($raw as $c) {
            if (!is_array($c) || trim(self::str($c, 'label')) === '') {
                continue;
            }
            $label = trim(self::str($c, 'label'));
            $clean = trim(strip_tags($label));
            $value = self::str($c, 'value') !== '' ? self::str($c, 'value') : (preg_match('/<[^>]*>/', $label) === 1 ? $clean : $label);
            $choices[] = new Choice($clean, $value, !empty($c['default']));
        }

        return $choices;
    }

    /** Convert Forms messages are HTML-escaped or HTML: the bridge shows text. */
    private static function text(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** @param array<mixed> $a */
    private static function str(array $a, string $key, string $default = ''): string
    {
        $v = $a[$key] ?? $default;

        return is_scalar($v) ? (string) $v : $default;
    }
}
