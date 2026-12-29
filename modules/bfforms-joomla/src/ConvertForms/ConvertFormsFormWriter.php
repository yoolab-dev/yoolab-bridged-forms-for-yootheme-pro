<?php

declare(strict_types=1);

namespace Bfforms\Joomla\ConvertForms;

use Bfforms\Value;
use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriter;

/**
 * Builder-first forms stored in Convert Forms (spec 0.5.0), through its own form model
 * (ConvertFormsFormGateway). Only the core keys of each field are written; every other key set in
 * the Convert Forms editor (description, CSS, limits, smart tags…) and every form setting is kept.
 * A new form gets Convert Forms' own defaults: no email is added (spec J-D2). Only the layout that
 * created or imported a form may write to it. Read from Convert Forms 5.2.7 Free.
 *
 * An element's `field_id` is the field's `key`, which never changes; the posted name can be edited
 * in Convert Forms (inputName()). Convert Forms has no pages: steps exist in the browser only.
 */
final class ConvertFormsFormWriter implements FormWriter
{
    /** Element field kind → Convert Forms field type. Consent is a checkbox with one choice. */
    private const TYPES = [
        'text' => 'text',
        'email' => 'email',
        'tel' => 'tel',
        'url' => 'url',
        'textarea' => 'textarea',
        'number' => 'number',
        'select' => 'dropdown',
        'radio' => 'radio',
        'checkbox' => 'checkbox',
        'consent' => 'checkbox',
        'hidden' => 'hidden',
    ];

    /** Fields with no input: the layout is YOOtheme's, so the builder never lists them. */
    private const LAYOUT = ['heading', 'html', 'divider', 'emptyspace'];

    private const CHOICE_TYPES = ['dropdown', 'radio', 'checkbox'];

    private const PLACEHOLDER_TYPES = ['text', 'email', 'tel', 'url', 'textarea', 'number', 'dropdown'];

    /** Keys that mean the same for every field type (kept when the kind changes). */
    private const GENERIC = ['key' => 1, 'name' => 1, 'description' => 1, 'cssclass' => 1, 'inputcssclass' => 1, 'hidelabel' => 1, 'size' => 1];

    /** @var array<int, array{id: int, title: string, params: array<string, mixed>, owner: string}|null> */
    private array $cache = [];

    public function __construct(private readonly ConvertFormsFormGateway $forms) {}

    public function provider(): string
    {
        return 'convertforms';
    }

    public function label(): string
    {
        return 'Convert Forms';
    }

    public function active(): bool
    {
        return $this->forms->active();
    }

    public function postsChoiceText(): bool
    {
        return false;
    }

    public function pages(): bool
    {
        return true;
    }

    public function kinds(): array
    {
        return array_keys(self::TYPES);
    }

    public function editUrl(string $formId): string
    {
        return ctype_digit($formId) ? $this->forms->adminUrl('view=form&layout=edit&id=' . $formId) : '';
    }

    public function entriesUrl(string $formId): string
    {
        return ctype_digit($formId) ? $this->forms->adminUrl('view=conversions&filter[form_id]=' . $formId) : '';
    }

    public function nameInputs(string $fieldId): array
    {
        // Convert Forms has no Name field (kinds()).
        return [$fieldId . '-first', $fieldId . '-last'];
    }

    public function inputName(string $formId, string $fieldId): string
    {
        $field = $this->field($formId, $fieldId);

        return $field !== null ? self::name($field) : $fieldId;
    }

    public function sync(string $formId, string $title, array $fields, string $owner): array
    {
        if (!$this->active()) {
            throw new \RuntimeException('bfforms: Convert Forms is not active');
        }
        if ($owner === '') {
            throw new \RuntimeException('bfforms: the form has no key; save it again');
        }
        self::refuseUnsupported($fields);

        $form = $this->load($formId);
        if ($form === null) {
            if (!$this->forms->canCreate()) {
                throw new \RuntimeException('bfforms: you are not allowed to create Convert Forms forms');
            }
            $params = $this->forms->formDefaults();
        } else {
            if (!$this->forms->canEdit()) {
                throw new \RuntimeException('bfforms: you are not allowed to edit Convert Forms forms');
            }
            // Only the layout that created or imported the form writes to it (same rule on WordPress).
            if ($form['owner'] !== $owner) {
                throw new \RuntimeException("bfforms: Convert Forms form {$formId} is not linked to this layout; import it from Components → Bridged Forms to design it here");
            }
            $params = $form['params'];
        }

        $existing = [];
        $tail = [];
        $submit = [];
        $names = [];
        $nextKey = 1;
        foreach (self::fieldList($params) as $f) {
            $nextKey = max($nextKey, Value::int($f['key']) + 1);
            $names[self::name($f)] = true;
            $type = Value::text($f['type'] ?? '');
            if ($type === 'submit') {
                $submit[] = $f;
            } elseif (in_array($type, self::LAYOUT, true)) {
                $tail[] = $f;
            } else {
                $existing[Value::text($f['key'])] = $f;
            }
        }

        $out = [];
        $overwritten = [];
        foreach ($fields as ['node' => $node]) {
            $props = $node->props;
            $key = Value::text($props['field_id'] ?? '');
            if (($node->type ?? '') === Canvas::NATIVE) {
                // Plugin field: moves with its element, untouched otherwise.
                if (!isset($existing[$key])) {
                    $node->props['sync_missing'] = true;
                    continue;
                }
                $field = $existing[$key];
                unset($existing[$key]);
                $out[] = $field;
                $node->props = ['label' => self::text(self::str($field, 'label')), 'field_required' => self::required($field), 'plugin_type' => self::str($field, 'type')] + $node->props;
                unset($node->props['sync_missing']);
                continue;
            }
            $kind = Value::text($props['field_kind'] ?? 'text');
            $current = isset($existing[$key]) && self::fits($existing[$key], $kind) ? $existing[$key] : null;
            $merged = Canvas::merge($props, $current !== null ? self::core($current, $kind) : []);
            $values = $merged['values'];
            foreach ($merged['conflicts'] as $option => $pair) {
                $overwritten[] = ['field' => Value::text($values['label'] ?? $key), 'option' => $option, 'plugin' => self::show($pair['plugin']), 'builder' => self::show($pair['builder'])];
            }
            $type = self::TYPES[$kind];
            if ($current === null && isset($existing[$key])) {
                // Kind changed in the builder: same key and name (submissions still match them);
                // only options that mean the same for any type survive.
                $current = ['type' => $type] + array_intersect_key($existing[$key], self::GENERIC) + $this->forms->fieldDefaults($type);
            }
            if ($current === null) {
                // Convert Forms' own naming: <type>_<key>.
                $name = $type . '_' . $nextKey;
                while (isset($names[$name])) {
                    $name = $type . '_' . ++$nextKey;
                }
                $names[$name] = true;
                $current = ['key' => (string) $nextKey++, 'type' => $type, 'name' => $name] + $this->forms->fieldDefaults($type);
            } else {
                unset($existing[$key]);
            }
            $field = self::apply($current, $values, $kind);
            $out[] = $field;

            // Back into the element: key, merged core values, snapshot of what Convert Forms holds.
            $node->props['field_id'] = Value::text($field['key']);
            $synced = self::core($field, $kind);
            foreach (Canvas::CORE as $option) {
                $node->props[$option] = $synced[$option];
            }
            $node->props[Canvas::SNAPSHOT] = Canvas::encodeSnapshot($synced);
        }

        // Fields added in Convert Forms with no element: kept, so submissions keep their data.
        $unplaced = [];
        foreach ($existing as $f) {
            $out[] = $f;
            $unplaced[] = self::describeField($f);
        }
        array_push($out, ...$tail);
        // The send button closes the form (Convert Forms' own rendering needs one).
        array_push($out, ...($submit !== [] ? $submit : [['key' => (string) $nextKey, 'type' => 'submit'] + $this->forms->fieldDefaults('submit')]));

        $list = [];
        foreach ($out as $f) {
            $list['fields' . Value::text($f['key'])] = $f;
        }
        $params['fields'] = $list;
        // The Tasks plugin deletes every task missing from this key: tasks are never ours to write.
        unset($params['tasks']);

        $title = $title !== '' ? $title : ($form['title'] ?? 'YOOtheme form ' . gmdate('Y-m-d H:i'));
        $id = (string) $this->forms->save($form['id'] ?? 0, $title, $params);
        if ($form === null) {
            $this->forms->claim((int) $id, $owner);
        }
        $this->cache = [];

        return ['id' => $id, 'unplaced' => $unplaced, 'overwritten' => $overwritten, 'notices' => []];
    }

    public function claim(string $formId, string $owner): void
    {
        if ($this->load($formId) === null) {
            throw new \RuntimeException("bfforms: Convert Forms form {$formId} does not exist");
        }
        if (!$this->forms->canEdit()) {
            throw new \RuntimeException('bfforms: you are not allowed to edit Convert Forms forms');
        }
        $this->forms->claim((int) $formId, $owner);
        $this->cache = [];
    }

    public function read(string $formId, string $fieldId, string $kind = ''): ?array
    {
        $field = $this->field($formId, $fieldId);

        return $field !== null ? self::core($field, $kind !== '' ? $kind : null) : null;
    }

    public function logic(string $formId, string $fieldId): ?array
    {
        // Conditional logic is a Pro feature whose format is not known yet (spec J-D5).
        return null;
    }

    public function forms(): array
    {
        return $this->forms->all();
    }

    public function describe(string $formId): ?array
    {
        $form = $this->load($formId);
        if ($form === null) {
            return null;
        }
        $fields = array_filter(self::fieldList($form['params']), static fn(array $f): bool => !in_array($f['type'] ?? '', ['submit', ...self::LAYOUT], true));

        return ['title' => $form['title'], 'pages' => [array_map(self::describeField(...), array_values($fields))]];
    }

    /**
     * Refuses a save Convert Forms could not hold, before anything is written.
     *
     * @param list<array{node: object{props: array<string, mixed>}&\stdClass, page: int}> $fields
     */
    private static function refuseUnsupported(array $fields): void
    {
        $unsupported = [];
        $empty = [];
        foreach ($fields as ['node' => $node]) {
            if (($node->type ?? '') !== Canvas::INPUT) {
                continue;
            }
            $kind = Value::text($node->props['field_kind'] ?? 'text');
            $label = trim(Value::text($node->props['label'] ?? '')) ?: $kind;
            if (!isset(self::TYPES[$kind])) {
                $unsupported[] = $label;
            } elseif (in_array($kind, ['select', 'radio', 'checkbox'], true) && trim(Value::text($node->props['field_choices_text'] ?? '')) === '') {
                $empty[] = $label;
            }
        }
        if ($unsupported !== []) {
            throw new \RuntimeException('bfforms: these field types cannot be saved in Convert Forms: ' . implode(', ', $unsupported));
        }
        if ($empty !== []) {
            throw new \RuntimeException('bfforms: these fields need at least one choice: ' . implode(', ', $empty));
        }
    }

    /** @return array<string, mixed>|null */
    private function field(string $formId, string $fieldId): ?array
    {
        $form = $fieldId !== '' ? $this->load($formId) : null;
        foreach ($form !== null ? self::fieldList($form['params']) : [] as $f) {
            if (Value::text($f['key']) === $fieldId) {
                return $f;
            }
        }

        return null;
    }

    /** @return array{id: int, title: string, params: array<string, mixed>, owner: string}|null */
    private function load(string $formId): ?array
    {
        if (!ctype_digit($formId)) {
            return null;
        }
        $id = (int) $formId;
        if (!array_key_exists($id, $this->cache)) {
            $this->cache[$id] = $this->forms->get($id);
        }

        return $this->cache[$id];
    }

    /**
     * Stored under `fields<key>`; the inner `key` is missing in some old forms.
     *
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>> fields in form order, each with a string key
     */
    private static function fieldList(array $params): array
    {
        $out = [];
        foreach (Value::maps($params['fields'] ?? []) as $index => $f) {
            $f['key'] = self::str($f, 'key') !== '' ? self::str($f, 'key') : (string) preg_replace('/\D+/', '', (string) $index);
            $out[] = $f;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $f
     * @return array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type: string}
     */
    private static function describeField(array $f): array
    {
        return [
            'id' => Value::text($f['key']),
            'label' => self::text(self::str($f, 'label')) ?: self::name($f),
            'required' => self::required($f),
            // Empty: not modelled by the builder (becomes a Plugin field, kept as is).
            'kind' => self::kindOf($f),
            'core' => self::core($f),
            'type' => self::str($f, 'type'),
        ];
    }

    /**
     * The stored field can hold the element's kind as it is. A checkbox holds both Checkboxes and
     * Consent; it stays what the element says, except several choices under a Consent.
     *
     * @param array<string, mixed> $f
     */
    private static function fits(array $f, string $kind): bool
    {
        return self::str($f, 'type') === self::TYPES[$kind] && ($kind !== 'consent' || count(self::choices($f)) <= 1);
    }

    /** @param array<string, mixed> $f */
    private static function kindOf(array $f): string
    {
        $type = self::str($f, 'type');
        if ($type === 'checkbox' && count(self::choices($f)) === 1) {
            return 'consent';
        }
        if ($type === 'dropdown' && self::str($f, 'multiple') === '1') {
            return '';
        }

        return (string) array_search($type, self::TYPES, true);
    }

    /**
     * Core values as the element stores them. A one-choice checkbox reads as Consent (its label is
     * the choice's), unless the element says it is a Checkboxes field.
     *
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function core(array $f, ?string $kind = null): array
    {
        $type = self::str($f, 'type');
        $consent = ($kind ?? self::kindOf($f)) === 'consent';
        $lines = [];
        if (!$consent && in_array($type, self::CHOICE_TYPES, true)) {
            foreach (self::choices($f) as $c) {
                $text = trim(self::str($c, 'label'));
                $value = self::str($c, 'value');
                $lines[] = $value === '' || $value === $text ? $text : "{$text}|{$value}";
            }
        }
        $first = array_values(self::choices($f))[0] ?? [];

        return [
            'label' => $consent ? self::str($first, 'label') : self::str($f, 'label'),
            'field_required' => self::required($f),
            'field_placeholder' => in_array($type, self::PLACEHOLDER_TYPES, true) ? self::str($f, 'placeholder') : '',
            'field_choices_text' => implode("\n", $lines),
            'field_default' => $type === 'hidden' ? self::str($f, 'value') : '',
            'field_accept_text' => '',
            'field_maxmb' => '',
            'field_multiple' => false,
            'field_maxfiles' => '',
        ];
    }

    /**
     * Writes core values into a field; other keys stay untouched.
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function apply(array $field, array $values, string $kind): array
    {
        $label = Value::text($values['label'] ?? '');
        // Always explicit: Convert Forms reads a missing key as required.
        $field['required'] = !empty($values['field_required']) ? '1' : '0';

        if ($kind === 'consent') {
            $field['label'] = self::str($field, 'label') !== '' ? $field['label'] : 'Consent';
            $choices = self::choices($field);
            $id = array_key_first($choices) ?? 1;
            $field['choices'] = ['choices' => [$id => ['label' => $label] + ($choices[$id] ?? self::NEW_CHOICE)]] + (is_array($field['choices'] ?? null) ? $field['choices'] : []);

            return $field;
        }

        $field['label'] = $label;
        if ($kind === 'hidden') {
            $field['required'] = '0';
            $field['value'] = Value::text($values['field_default'] ?? '');

            return $field;
        }
        $placeholder = Value::text($values['field_placeholder'] ?? '');
        // An unset key stays unset, so a first save after an import changes nothing.
        if (in_array(self::TYPES[$kind], self::PLACEHOLDER_TYPES, true) && $placeholder !== self::str($field, 'placeholder')) {
            $field['placeholder'] = $placeholder;
        }
        if (in_array(self::TYPES[$kind], self::CHOICE_TYPES, true) && self::core($field, $kind)['field_choices_text'] !== Value::text($values['field_choices_text'] ?? '')) {
            // A choice whose label still exists keeps its id and other settings (calculation value,
            // default); new choices take the next free id.
            $old = [];
            $max = 0;
            foreach (self::choices($field) as $id => $c) {
                $old[trim(self::str($c, 'label'))] ??= [$id, $c];
                $max = max($max, (int) $id);
            }
            $choices = [];
            foreach (preg_split('/\R/', Value::text($values['field_choices_text'] ?? '')) ?: [] as $line) {
                if (trim($line) === '') {
                    continue;
                }
                [$text, $value] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
                [$id, $prior] = $old[$text] ?? [null, []];
                if ($id === null || isset($choices[$id])) {
                    $id = ++$max;
                    $prior = self::NEW_CHOICE;
                }
                $choices[$id] = ['label' => $text, 'value' => $value] + $prior;
            }
            $field['choices'] = ['choices' => $choices] + (is_array($field['choices'] ?? null) ? $field['choices'] : []);
        }

        return $field;
    }

    private const NEW_CHOICE = ['label' => '', 'value' => '', 'calc-value' => ''];

    /**
     * Choices with a label, by id.
     *
     * @param array<string, mixed> $f
     * @return array<int|string, array<string, mixed>>
     */
    private static function choices(array $f): array
    {
        $raw = is_array($f['choices'] ?? null) && is_array($f['choices']['choices'] ?? null) ? $f['choices']['choices'] : [];

        return array_filter(Value::maps($raw), static fn(array $c): bool => trim(self::str($c, 'label')) !== '');
    }

    /**
     * The posted name: the field's name, or Convert Forms' fallback "<type>_<key>".
     *
     * @param array<string, mixed> $f
     */
    private static function name(array $f): string
    {
        return self::str($f, 'name') !== '' ? self::str($f, 'name') : self::str($f, 'type') . '_' . self::str($f, 'key');
    }

    /** @param array<string, mixed> $f */
    private static function required(array $f): bool
    {
        return self::str($f, 'required', self::str($f, 'type') === 'hidden' ? '0' : '1') === '1';
    }

    private static function text(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function show(mixed $v): string
    {
        if (is_bool($v)) {
            return $v ? 'yes' : 'no';
        }

        return is_scalar($v) ? (string) $v : '';
    }

    /** @param array<mixed> $a */
    private static function str(array $a, string $key, string $default = ''): string
    {
        $v = $a[$key] ?? $default;

        return is_scalar($v) ? (string) $v : $default;
    }
}
