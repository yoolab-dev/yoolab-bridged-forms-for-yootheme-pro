<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Gf;

use Bfforms\I18n;
use Bfforms\Value;
use Bfforms\Adapter\AdapterInterface;
use Bfforms\Adapter\FormNotFound;
use Bfforms\Adapter\FormRef;
use Bfforms\Embed\EmbedHints;
use Bfforms\Schema\Choice;
use Bfforms\Schema\Field;
use Bfforms\Schema\FormSchema;
use Bfforms\Submit\RenderExtras;
use Bfforms\Submit\SubmitResult;
use Bfforms\Submit\UploadedFile;

/**
 * Gravity Forms → normalised schema, and submission through GFAPI::submit_form() (spec §5, F2).
 * Read from Gravity Forms 3.2.2.
 *
 * Field ids are GF's: "5" for a simple field, "1.3" for one input of a composite field (Name).
 * GF posts every input as `input_<id with "." → "_">`; submit() rebuilds those names.
 */
final class GfAdapter implements AdapterInterface
{
    /** Hidden bridge field carrying the nonce checked for logged-in visitors (review S4). */
    public const NONCE_FIELD = '_bf_gf_nonce';

    /** GF field types the bridge renders, mapped to bridge field types. */
    private const TYPE_MAP = [
        'text' => 'text',
        'email' => 'email',
        'phone' => 'tel',
        'website' => 'url',
        'number' => 'number',
        'date' => 'date',
        'textarea' => 'textarea',
        'select' => 'select',
        'multiselect' => 'select',
        'radio' => 'radio',
        'checkbox' => 'checkbox',
        'consent' => 'consent',
        'hidden' => 'hidden',
        'name' => 'name',
        'fileupload' => 'file',
    ];

    /** Fields with no input (layout only). */
    private const IGNORED = ['html', 'section', 'honeypot', 'submit', 'page'];

    /** Why a type cannot be bridged; anything else not mapped gets a generic reason. */
    private const UNSUPPORTED_REASONS = [
        'captcha' => 'Gravity Forms captchas are rendered by Gravity Forms; use embed mode.',
        'page' => 'Multi-page forms arrive in a later version.',
        'address' => 'Address fields (country and state lists) arrive in a later version.',
        'list' => 'List fields are not supported.',
        'time' => 'Time fields are not supported yet.',
        'repeater' => 'Repeaters are not supported.',
    ];

    /** Name inputs GF itself requires when the field is required (first and last name). */
    private const NAME_REQUIRED_INPUTS = ['3', '6'];

    /** GF date formats (field dateFormat) → PHP date() pattern; the bridge posts Y-m-d. */
    private const DATE_FORMATS = [
        'mdy' => 'm/d/Y',
        'dmy' => 'd/m/Y',
        'dmy_dash' => 'd-m-Y',
        'dmy_dot' => 'd.m.Y',
        'ymd_slash' => 'Y/m/d',
        'ymd_dash' => 'Y-m-d',
        'ymd_dot' => 'Y.m.d',
    ];

    public function __construct(private readonly GfSource $source) {}

    public function id(): string
    {
        return 'gf';
    }

    public function title(): string
    {
        return 'Gravity Forms';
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
     * GF has no form state classes: after an AJAX submit it re-renders the form (errors) or
     * replaces it with its confirmation. With no states declared, the embed script reads the
     * confirmation's presence as success; errors stay on GF's own tips and summary.
     */
    public function embedHints(): EmbedHints
    {
        return new EmbedHints(
            response: 'gform_confirmation_message',
            tip: 'validation_message',
            okStates: [],
            failStates: [],
            sentEvent: '',
            failEvents: [],
        );
    }

    public function renderExtras(string $formId): RenderExtras
    {
        $this->form($formId);

        return new RenderExtras($this->source->hiddenFields($formId));
    }

    public function tokenFields(): array
    {
        return [self::NONCE_FIELD];
    }

    public function getSchema(string $formId): FormSchema
    {
        $form = $this->form($formId);
        $fields = [];
        foreach ($form['fields'] as $gf) {
            foreach ($this->fields($gf) as $field) {
                $fields[$field->id] ??= $field;
            }
        }

        return new FormSchema($this->id(), $formId, $form['title'], array_values($fields));
    }

    public function submit(string $formId, array $values, array $tokens, array $files = [], string $clientIp = ''): SubmitResult
    {
        $form = $this->form($formId);
        if (!$this->source->verifyToken($formId, (string) ($tokens[self::NONCE_FIELD] ?? ''))) {
            return SubmitResult::error(I18n::t('Your session has expired. Reload the page and try again.'));
        }
        // An upload field reads $_FILES['input_<id>']: one file, or (multiple files, GF 2.9.18+)
        // the list shape PHP builds for input_<id>[] — GF then skips its async uploader.
        $multi = [];
        foreach ($form['fields'] as $gf) {
            if (($gf['type'] ?? '') === 'fileupload' && ($gf['multipleFiles'] ?? false) === true) {
                $multi[self::str($gf, 'id')] = true;
            }
        }
        $uploads = [];
        foreach ($files as $id => $list) {
            // GF refuses such a list as a whole, without saying which field.
            $problem = isset($multi[(string) $id]) ? UploadedFile::problem($list) : '';
            if ($problem !== '') {
                return SubmitResult::invalid($this->source->invalidSummary(), [(string) $id => $problem]);
            }
            if ($list !== []) {
                $uploads['input_' . $id] = isset($multi[(string) $id]) ? UploadedFile::toPhpList($list) : $list[0]->toPhp();
            }
        }
        $result = $this->source->submit($formId, $this->inputs($formId, $form['fields'], $values), $uploads)
            ?? throw FormNotFound::for($this->id(), $formId);

        if (is_string($result['error'] ?? null)) {
            return SubmitResult::error($result['error'] !== '' ? $result['error'] : I18n::t('The form could not be sent.'));
        }
        if (($result['is_valid'] ?? false) !== true) {
            return SubmitResult::invalid($this->source->invalidSummary(), self::errors($result['validation_messages'] ?? null, $form['fields']));
        }

        // A draft ("save and continue") is valid to GF without any check and is not a submission: no entry
        // exists. The bridge never asks for one.
        if (($result['resume_token'] ?? null) !== null) {
            return SubmitResult::error(I18n::t('The form could not be sent.'));
        }

        // A redirect confirmation has no text: the element's own success message is shown.
        $message = ($result['confirmation_type'] ?? 'message') === 'message' && is_string($result['confirmation_message'] ?? null)
            ? self::text($result['confirmation_message'])
            : '';

        // GF confirms a submission it files as spam like any other: only this flag tells them apart.
        return SubmitResult::sent($message, spam: !empty($result['is_spam']));
    }

    /** @return array{title: string, fields: list<array<string, mixed>>} */
    private function form(string $formId): array
    {
        return $this->source->form($formId) ?? throw FormNotFound::for($this->id(), $formId);
    }

    /**
     * One GF field → zero or more bridge fields (a Name field gives one per visible input).
     *
     * @param array<string, mixed> $gf
     * @return list<Field>
     */
    private function fields(array $gf): array
    {
        $type = self::str($gf, 'type');
        $id = self::str($gf, 'id');
        $label = trim(strip_tags(self::str($gf, 'label')));
        $required = ($gf['isRequired'] ?? false) === true;
        $visibility = self::str($gf, 'visibility');
        if ($id === '' || in_array($type, self::IGNORED, true) || in_array($visibility, ['administrative', 'hidden'], true)) {
            return [];
        }
        $unsupported = fn(string $reason): array => [new Field(id: $id, type: Field::UNSUPPORTED, label: $label ?: $id, required: $required, unsupportedReason: $reason)];

        if (!isset(self::TYPE_MAP[$type])) {
            return $unsupported(self::UNSUPPORTED_REASONS[$type] ?? sprintf('The Gravity Forms field type "%s" is not supported.', $type));
        }
        if ($type === 'email' && ($gf['emailConfirmEnabled'] ?? false) === true) {
            return $unsupported('Email fields with a confirmation input are not supported yet.');
        }
        if ($type === 'radio' && ($gf['enableOtherChoice'] ?? false) === true) {
            return $unsupported('Radio buttons with an "Other" choice are not supported yet.');
        }
        if ($type === 'date' && self::str($gf, 'dateType') !== 'datepicker' && self::str($gf, 'dateType') !== '') {
            return $unsupported('Only date pickers are supported; date fields and drop-downs arrive later.');
        }

        $placeholder = self::str($gf, 'placeholder');
        $default = self::str($gf, 'defaultValue');
        $maxLength = isset($gf['maxLength']) && is_numeric($gf['maxLength']) && (int) $gf['maxLength'] > 0 ? (int) $gf['maxLength'] : null;

        return match ($type) {
            'name' => $this->nameFields($id, $label, $required, $gf),
            'select', 'multiselect', 'radio', 'checkbox' => [new Field(
                id: $id,
                type: self::TYPE_MAP[$type],
                label: $label,
                required: $required,
                choices: self::choices($gf),
                multiple: $type === 'multiselect' || $type === 'checkbox',
                placeholder: $type === 'select' ? $placeholder : '',
            )],
            'consent' => [new Field(id: $id, type: 'consent', label: trim(strip_tags(self::str($gf, 'checkboxLabel'))) ?: $label, required: $required)],
            'hidden' => [new Field(id: $id, type: 'hidden', label: $label, default: $default)],
            'fileupload' => [new Field(
                id: $id,
                type: 'file',
                label: $label,
                required: $required,
                // "pdf, .JPG" → [".pdf", ".jpg"]; empty = any type GF itself allows.
                accept: array_values(array_unique(array_map(
                    static fn(string $e): string => '.' . ltrim(strtolower(trim($e)), '.'),
                    array_filter(explode(',', self::str($gf, 'allowedExtensions')), static fn(string $e): bool => trim($e) !== ''),
                ))),
                // GF stores the limit in MB; empty means WordPress' own upload limit.
                maxBytes: is_numeric($gf['maxFileSize'] ?? null) && (int) $gf['maxFileSize'] > 0 ? (int) $gf['maxFileSize'] * 1024 * 1024 : null,
                multiple: ($gf['multipleFiles'] ?? false) === true,
                // Empty = no limit of GF's own (the bridge still caps at SubmitHandler::MAX_FILES).
                maxFiles: ($gf['multipleFiles'] ?? false) === true && is_numeric($gf['maxFiles'] ?? null) && (int) $gf['maxFiles'] > 0 ? (int) $gf['maxFiles'] : null,
            )],
            'number' => [new Field(
                id: $id,
                type: 'number',
                label: $label,
                required: $required,
                placeholder: $placeholder,
                default: $default,
                min: is_numeric($gf['rangeMin'] ?? null) ? (string) $gf['rangeMin'] : null,
                max: is_numeric($gf['rangeMax'] ?? null) ? (string) $gf['rangeMax'] : null,
            )],
            default => [new Field(
                id: $id,
                type: self::TYPE_MAP[$type],
                label: $label,
                required: $required,
                placeholder: $placeholder,
                default: $type === 'date' ? '' : $default,
                maxLength: in_array($type, ['text', 'textarea'], true) ? $maxLength : null,
            )],
        };
    }

    /**
     * @param array<string, mixed> $gf
     * @return list<Field>
     */
    private function nameFields(string $id, string $label, bool $required, array $gf): array
    {
        $fields = [];
        foreach (self::subInputs($gf) as $input) {
            if (($input['isHidden'] ?? false) === true) {
                continue;
            }
            $inputId = self::str($input, 'id');
            $sub = trim(strip_tags(self::str($input, 'customLabel') ?: self::str($input, 'label')));
            $fields[] = new Field(
                id: $inputId,
                type: 'text',
                label: $sub !== '' ? sprintf('%s — %s', $label, $sub) : $label,
                required: $required && in_array(substr($inputId, strlen($id) + 1), self::NAME_REQUIRED_INPUTS, true),
                placeholder: self::str($input, 'placeholder'),
            );
        }

        return $fields;
    }

    /**
     * Bridge values → GF input names, the way GF's own markup posts them.
     *
     * @param list<array<string, mixed>> $gfFields
     * @param array<string, string|list<string>> $values
     * @return array<string, string|list<string>>
     */
    private function inputs(string $formId, array $gfFields, array $values): array
    {
        $out = [];
        foreach ($gfFields as $gf) {
            $id = self::str($gf, 'id');
            $type = self::str($gf, 'type');
            switch ($type) {
                case 'name':
                    foreach (self::subInputs($gf) as $input) {
                        $inputId = self::str($input, 'id');
                        if (is_string($values[$inputId] ?? null)) {
                            $out[self::name($inputId)] = $values[$inputId];
                        }
                    }
                    break;
                case 'checkbox':
                    // Each choice has its own input (7.1, 7.2…), in choice order.
                    $picked = (array) ($values[$id] ?? []);
                    $inputs = self::subInputs($gf);
                    foreach (self::choices($gf) as $i => $choice) {
                        $inputId = self::str($inputs[$i] ?? [], 'id');
                        if ($inputId !== '' && in_array($choice->value, $picked, true)) {
                            $out[self::name($inputId)] = $choice->value;
                        }
                    }
                    break;
                case 'multiselect':
                    if (isset($values[$id])) {
                        $out[self::name($id)] = (array) $values[$id];
                    }
                    break;
                case 'consent':
                    // GF's markup posts .1 (checked), .2 (the label shown) and .3 (the form
                    // revision); GF compares .2/.3 with the current ones before accepting .1.
                    if (in_array($values[$id] ?? '', ['1', 'on', 'yes', 'true'], true)) {
                        $out[self::name($id . '.1')] = '1';
                        $out[self::name($id . '.2')] = self::str($gf, 'checkboxLabel');
                        $out[self::name($id . '.3')] = $this->source->revisionId($formId);
                    }
                    break;
                case 'date':
                    if (is_string($values[$id] ?? null)) {
                        $out[self::name($id)] = self::date($values[$id], self::str($gf, 'dateFormat') ?: 'mdy');
                    }
                    break;
                default:
                    if (isset($values[$id])) {
                        $out[self::name($id)] = is_array($values[$id]) ? (string) ($values[$id][0] ?? '') : $values[$id];
                    }
            }
        }

        return $out;
    }

    /**
     * GF keys errors by field id; a Name field's error goes on its first visible input.
     *
     * @param list<array<string, mixed>> $gfFields
     * @return array<string, string>
     */
    private static function errors(mixed $messages, array $gfFields): array
    {
        $errors = [];
        if (!is_array($messages)) {
            return $errors;
        }
        foreach ($gfFields as $gf) {
            $id = self::str($gf, 'id');
            if (!is_string($messages[$id] ?? null)) {
                continue;
            }
            $target = $id;
            if (self::str($gf, 'type') === 'name') {
                foreach (self::subInputs($gf) as $input) {
                    if (($input['isHidden'] ?? false) !== true) {
                        $target = self::str($input, 'id');
                        break;
                    }
                }
            }
            $errors[$target] = self::text($messages[$id]);
        }

        return $errors;
    }

    /** "1.3" → "input_1_3". */
    private static function name(string $inputId): string
    {
        return 'input_' . str_replace('.', '_', $inputId);
    }

    /** Y-m-d (the native date input) → the field's GF format; anything else is passed as is for GF to judge. */
    private static function date(string $value, string $format): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return $value;
        }

        return $date->format(self::DATE_FORMATS[$format] ?? 'm/d/Y');
    }

    /**
     * @param array<string, mixed> $gf
     * @return list<Choice>
     */
    private static function choices(array $gf): array
    {
        $choices = [];
        foreach (is_array($gf['choices'] ?? null) ? $gf['choices'] : [] as $c) {
            if (!is_array($c)) {
                continue;
            }
            $text = trim(strip_tags(self::str($c, 'text')));
            // GF posts the value; with "show values" off it equals the text.
            $value = array_key_exists('value', $c) && is_scalar($c['value']) ? (string) $c['value'] : $text;
            $choices[] = new Choice($text, $value, ($c['isSelected'] ?? false) === true);
        }

        return $choices;
    }

    /**
     * @param array<string, mixed> $gf
     * @return list<array<string, mixed>>
     */
    private static function subInputs(array $gf): array
    {
        return array_values(Value::maps($gf['inputs'] ?? []));
    }

    /** GF messages and confirmations are HTML: the bridge shows text. */
    private static function text(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** @param array<mixed> $a */
    private static function str(array $a, string $key): string
    {
        $v = $a[$key] ?? '';

        return is_scalar($v) ? (string) $v : '';
    }
}
