<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Gf;

use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriter;

/**
 * Builder-first forms stored in Gravity Forms (PoC), through GF's public API (GFAPI::add_form,
 * GFAPI::get_form, GFAPI::update_form). Only the core props of each field are written; any other
 * property set in the GF editor (conditional logic, CSS class, admin label…) is kept as is.
 */
final class GfFormWriter implements FormWriter
{
    public const MIN_VERSION = '3.0';

    /** Element field kind → GF field type. */
    private const TYPES = [
        'text' => 'text',
        'email' => 'email',
        'tel' => 'phone',
        'url' => 'website',
        'textarea' => 'textarea',
        'number' => 'number',
        'select' => 'select',
        'radio' => 'radio',
        'checkbox' => 'checkbox',
        'consent' => 'consent',
        'date' => 'date',
        'hidden' => 'hidden',
        'name' => 'name',
        'file' => 'fileupload',
    ];

    /** GF rule operators the browser evaluates (bfforms-logic.js); any other leaves the field visible. */
    private const LOGIC_OPS = ['is', 'isnot', '>', '<', 'contains', 'starts_with', 'ends_with'];

    /** @var array<string, array<string, mixed>|null> */
    private array $cache = [];

    public function provider(): string
    {
        return 'gf';
    }

    public function editUrl(string $formId): string
    {
        return ctype_digit($formId) ? admin_url('admin.php?page=gf_edit_forms&id=' . $formId) : '';
    }

    public function sync(string $formId, string $title, array $fields): array
    {
        if (!class_exists(\GFAPI::class) || !class_exists(\GFForms::class)) {
            throw new \RuntimeException('bfforms: Gravity Forms is not active');
        }
        // Builder-first supports Gravity Forms 3.x only (spec §15, user decision 2026-12-12).
        if (version_compare(\GFForms::$version, self::MIN_VERSION, '<')) {
            throw new \RuntimeException(sprintf('bfforms: Gravity Forms %s or later is required to design forms in the builder (found %s)', self::MIN_VERSION, \GFForms::$version));
        }
        $form = $formId !== '' ? $this->load($formId) : null;
        if ($form === null) {
            $id = \GFAPI::add_form([
                'title' => $title !== '' ? $title : 'YOOtheme form ' . gmdate('Y-m-d H:i'),
                'fields' => [],
                'labelPlacement' => 'top_label',
                'descriptionPlacement' => 'below',
                'button' => ['type' => 'text', 'text' => 'Submit'],
            ]);
            if ($id instanceof \WP_Error) {
                throw new \RuntimeException('bfforms: GFAPI::add_form failed: ' . $id->get_error_message());
            }
            $formId = (string) $id;
            $form = $this->load($formId) ?? throw new \RuntimeException("bfforms: Gravity Forms form {$formId} vanished after creation");
        }

        $existing = [];
        $pageIds = [];
        $nextId = 1;
        foreach ((array) ($form['fields'] ?? []) as $f) {
            $nextId = max($nextId, (int) $f['id'] + 1);
            if (($f['type'] ?? '') === 'page') {
                $pageIds[] = (int) $f['id'];
            } else {
                $existing[(string) $f['id']] = $f;
            }
        }

        $out = [];
        $page = 1;
        $overwritten = [];
        foreach ($fields as ['node' => $node, 'page' => $fieldPage]) {
            while ($page < $fieldPage) {
                ++$page;
                $out[] = ['type' => 'page', 'id' => array_shift($pageIds) ?? $nextId++, 'pageNumber' => $page, 'label' => '',
                    'nextButton' => ['type' => 'text', 'text' => 'Next'], 'previousButton' => ['type' => 'text', 'text' => 'Previous']];
            }
            $props = $node->props;
            if (($node->type ?? '') === Canvas::NATIVE) {
                // Plugin field: the GF field moves with its element, untouched otherwise.
                $gfId = (string) ($props['field_id'] ?? '');
                if (!isset($existing[$gfId])) {
                    $node->props['sync_missing'] = true;
                    continue;
                }
                $field = $existing[$gfId];
                unset($existing[$gfId]);
                $field['pageNumber'] = $page;
                $out[] = $field;
                $node->props = ['label' => trim(strip_tags((string) ($field['label'] ?? ''))), 'field_required' => !empty($field['isRequired']), 'plugin_type' => (string) ($field['type'] ?? '')] + $node->props;
                unset($node->props['sync_missing']);
                continue;
            }
            $kind = (string) ($props['field_kind'] ?? 'text');
            $type = self::TYPES[$kind] ?? 'text';
            $gfId = (string) ($props['field_id'] ?? '');
            $current = isset($existing[$gfId]) && ($existing[$gfId]['type'] ?? '') === $type ? $existing[$gfId] : null;
            $merged = Canvas::merge($props, $current !== null ? self::core($current) : []);
            $values = $merged['values'];
            foreach ($merged['conflicts'] as $key => $pair) {
                $overwritten[] = ['field' => (string) ($values['label'] ?? $gfId), 'option' => $key, 'plugin' => self::show($pair['plugin']), 'builder' => self::show($pair['builder'])];
            }
            if ($current === null) {
                $current = ['type' => $type, 'id' => $nextId++];
            } else {
                unset($existing[$gfId]);
            }
            $field = self::apply($current, $values, $kind);
            $field['pageNumber'] = $page;
            $out[] = $field;

            // Back into the element: id, merged core values, snapshot of what GF now holds.
            $node->props['field_id'] = (string) $field['id'];
            $synced = self::core($field);
            foreach (Canvas::CORE as $key) {
                $node->props[$key] = $synced[$key];
            }
            $node->props[Canvas::SNAPSHOT] = Canvas::encodeSnapshot($synced);
        }

        // Fields edited in GF with no element: kept on the last page so their entries keep data.
        $unplaced = [];
        foreach ($existing as $f) {
            $f['pageNumber'] = $page;
            $out[] = $f;
            $unplaced[] = self::describeField($f);
        }

        $form['fields'] = $out;
        if ($page > 1) {
            $form['pagination'] = ['type' => 'steps', 'pages' => array_fill(0, $page, ''), 'display_progressbar_on_confirmation' => false];
            $form['lastPageButton'] = ['type' => 'text', 'text' => 'Previous'];
        } else {
            unset($form['pagination'], $form['lastPageButton']);
        }

        $result = \GFAPI::update_form($form, (int) $formId);
        if ($result instanceof \WP_Error) {
            throw new \RuntimeException("bfforms: GFAPI::update_form failed for form {$formId}: " . $result->get_error_message());
        }
        unset($this->cache[$formId]);

        return ['id' => $formId, 'unplaced' => $unplaced, 'overwritten' => $overwritten];
    }

    public function read(string $formId, string $fieldId): ?array
    {
        $form = $formId !== '' && $fieldId !== '' ? $this->load($formId) : null;
        foreach ($form['fields'] ?? [] as $f) {
            if ((string) $f['id'] === $fieldId) {
                return self::core($f);
            }
        }

        return null;
    }

    public function logic(string $formId, string $fieldId): ?array
    {
        $form = $formId !== '' && $fieldId !== '' ? $this->load($formId) : null;
        foreach ($form['fields'] ?? [] as $f) {
            if ((string) $f['id'] === $fieldId) {
                return self::logicOf($f);
            }
        }

        return null;
    }

    /**
     * GF `conditionalLogic` → the browser's rule (null: none, disabled, or not evaluable).
     *
     * @param array<string, mixed> $field GF field
     * @return array{action: 'show'|'hide', match: 'all'|'any', rules: list<array{field: string, op: string, value: string}>}|null
     */
    public static function logicOf(array $field): ?array
    {
        $logic = $field['conditionalLogic'] ?? null;
        if (!is_array($logic) || !is_array($logic['rules'] ?? null) || $logic['rules'] === []) {
            return null;
        }
        $rules = [];
        foreach ($logic['rules'] as $rule) {
            $op = is_array($rule) ? (string) ($rule['operator'] ?? '') : '';
            $source = is_array($rule) ? (string) ($rule['fieldId'] ?? '') : '';
            // Only rules on another field's value (not entry meta such as "created_by").
            if (!in_array($op, self::LOGIC_OPS, true) || !preg_match('/^\d+(\.\d+)?$/', $source)) {
                return null;
            }
            $rules[] = ['field' => $source, 'op' => $op, 'value' => (string) ($rule['value'] ?? '')];
        }

        return [
            'action' => ($logic['actionType'] ?? 'show') === 'hide' ? 'hide' : 'show',
            'match' => ($logic['logicType'] ?? 'all') === 'any' ? 'any' : 'all',
            'rules' => $rules,
        ];
    }

    public function forms(): array
    {
        if (!class_exists(\GFAPI::class)) {
            return [];
        }
        $out = [];
        foreach (\GFAPI::get_forms(true, false, 'title') as $form) {
            $out[] = ['id' => (string) $form['id'], 'title' => (string) $form['title']];
        }

        return $out;
    }

    public function describe(string $formId): ?array
    {
        $form = $formId !== '' ? $this->load($formId) : null;
        if ($form === null) {
            return null;
        }
        $pages = [[]];
        foreach ((array) ($form['fields'] ?? []) as $f) {
            if (($f['type'] ?? '') === 'page') {
                $pages[] = [];
            } else {
                $pages[array_key_last($pages)][] = self::describeField($f);
            }
        }

        return ['title' => (string) ($form['title'] ?? ''), 'pages' => $pages];
    }

    /**
     * @param array<string, mixed> $f GF field
     * @return array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type: string}
     */
    private static function describeField(array $f): array
    {
        $type = (string) ($f['type'] ?? '');

        return [
            'id' => (string) $f['id'],
            'label' => trim(strip_tags((string) ($f['label'] ?? ''))) ?: (string) $f['id'],
            'required' => !empty($f['isRequired']),
            // Empty: a GF field type the builder does not model (becomes a Plugin field).
            'kind' => (string) (array_flip(self::TYPES)[$type] ?? ''),
            'core' => self::core($f),
            'type' => $type,
        ];
    }

    private static function show(mixed $v): string
    {
        if (is_bool($v)) {
            return $v ? 'yes' : 'no';
        }

        return is_scalar($v) ? (string) $v : '';
    }

    /** @return array<string, mixed>|null GF form with plain-array fields */
    private function load(string $formId): ?array
    {
        if (!array_key_exists($formId, $this->cache)) {
            $form = class_exists(\GFAPI::class) ? \GFAPI::get_form((int) $formId) : false;
            // GF_Field objects → arrays (they serialise their public properties).
            $this->cache[$formId] = is_array($form) ? json_decode((string) json_encode($form), true) : null;
        }

        return $this->cache[$formId];
    }

    /**
     * Core values as the element stores them.
     *
     * @param array<string, mixed> $f GF field
     * @return array<string, mixed>
     */
    private static function core(array $f): array
    {
        $lines = [];
        foreach ((array) ($f['choices'] ?? []) as $c) {
            $text = (string) ($c['text'] ?? '');
            $value = (string) ($c['value'] ?? $text);
            $lines[] = $value === $text ? $text : "{$text}|{$value}";
        }

        return [
            'label' => ($f['type'] ?? '') === 'consent' ? (string) ($f['checkboxLabel'] ?? $f['label'] ?? '') : (string) ($f['label'] ?? ''),
            'field_required' => !empty($f['isRequired']),
            'field_placeholder' => (string) ($f['placeholder'] ?? ''),
            'field_choices_text' => implode("\n", $lines),
            'field_default' => ($f['type'] ?? '') === 'hidden' ? (string) ($f['defaultValue'] ?? '') : '',
            'field_accept_text' => ($f['type'] ?? '') === 'fileupload' ? (string) ($f['allowedExtensions'] ?? '') : '',
            'field_maxmb' => ($f['type'] ?? '') === 'fileupload' && is_numeric($f['maxFileSize'] ?? null) ? (string) $f['maxFileSize'] : '',
            'field_multiple' => ($f['type'] ?? '') === 'fileupload' && !empty($f['multipleFiles']),
            'field_maxfiles' => ($f['type'] ?? '') === 'fileupload' && is_numeric($f['maxFiles'] ?? null) ? (string) $f['maxFiles'] : '',
        ];
    }

    /**
     * Writes core values into a GF field array; other properties stay untouched.
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function apply(array $field, array $values, string $kind): array
    {
        $id = (int) $field['id'];
        $label = (string) ($values['label'] ?? '');
        $field['isRequired'] = !empty($values['field_required']);

        if ($kind === 'consent') {
            $field['label'] = $field['label'] ?? 'Consent';
            $field['checkboxLabel'] = $label;
            $field['inputs'] = [
                ['id' => "{$id}.1", 'label' => 'Consent', 'name' => ''],
                ['id' => "{$id}.2", 'label' => 'Text', 'name' => '', 'isHidden' => true],
                ['id' => "{$id}.3", 'label' => 'Description', 'name' => '', 'isHidden' => true],
            ];

            return $field;
        }

        $field['label'] = $label;
        if ($kind === 'hidden') {
            $field['defaultValue'] = (string) ($values['field_default'] ?? '');

            return $field;
        }
        if ($kind === 'name') {
            // First and last only; GF's own name field with its other inputs hidden.
            $field['nameFormat'] = 'advanced';
            $field['inputs'] = [
                ['id' => "{$id}.2", 'label' => 'Prefix', 'name' => '', 'isHidden' => true],
                ['id' => "{$id}.3", 'label' => 'First', 'name' => ''],
                ['id' => "{$id}.4", 'label' => 'Middle', 'name' => '', 'isHidden' => true],
                ['id' => "{$id}.6", 'label' => 'Last', 'name' => ''],
                ['id' => "{$id}.8", 'label' => 'Suffix', 'name' => '', 'isHidden' => true],
            ];

            return $field;
        }
        if ($kind === 'file') {
            // GF's own format: lower case, no dots, comma separated.
            $field['allowedExtensions'] = implode(',', array_values(array_unique(array_filter(array_map(
                static fn(string $e): string => ltrim(strtolower(trim($e)), '.'),
                explode(',', (string) ($values['field_accept_text'] ?? '')),
            )))));
            $field['maxFileSize'] = is_numeric($values['field_maxmb'] ?? null) ? (string) $values['field_maxmb'] : '';
            $field['multipleFiles'] = !empty($values['field_multiple']);
            $field['maxFiles'] = !empty($values['field_multiple']) && is_numeric($values['field_maxfiles'] ?? null) ? (string) $values['field_maxfiles'] : '';

            return $field;
        }
        if (in_array($kind, ['text', 'email', 'tel', 'url', 'textarea', 'number', 'select', 'date'], true)) {
            $field['placeholder'] = (string) ($values['field_placeholder'] ?? '');
        }
        if ($kind === 'tel') {
            $field['phoneFormat'] ??= 'international';
        }
        if ($kind === 'date') {
            $field['dateType'] = 'datepicker';
            $field['dateFormat'] ??= 'ymd_dash';
        }

        // Choices unchanged: keep GF's own arrays (price, pre-selection, inputs) untouched.
        $sameChoices = isset($field['choices']) && self::core($field)['field_choices_text'] === (string) ($values['field_choices_text'] ?? '');
        if (in_array($kind, ['select', 'radio', 'checkbox'], true) && !$sameChoices) {
            $choices = [];
            $valued = false;
            foreach (preg_split('/\R/', (string) ($values['field_choices_text'] ?? '')) ?: [] as $line) {
                if (trim($line) === '') {
                    continue;
                }
                [$text, $value] = array_pad(array_map('trim', explode('|', $line, 2)), 2, null);
                $value ??= $text;
                $valued = $valued || $value !== $text;
                $choices[] = ['text' => $text, 'value' => $value, 'isSelected' => false, 'price' => ''];
            }
            $field['choices'] = $choices;
            $field['enableChoiceValue'] = $valued;
            if ($kind === 'checkbox') {
                // GF numbers checkbox inputs id.1, id.2… and skips multiples of 10.
                $inputs = [];
                $n = 0;
                foreach ($choices as $c) {
                    ++$n;
                    if ($n % 10 === 0) {
                        ++$n;
                    }
                    $inputs[] = ['id' => "{$id}.{$n}", 'label' => $c['text'], 'name' => ''];
                }
                $field['inputs'] = $inputs;
            }
        }

        return $field;
    }
}
