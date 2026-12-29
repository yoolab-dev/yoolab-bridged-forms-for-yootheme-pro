<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Gf;

use Bfforms\Value;
use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriter;

/**
 * Builder-first forms stored in Gravity Forms (PoC), through GF's public API (GfFormGateway). Only
 * the core props of each field are written; any other property set in the GF editor (conditional
 * logic, CSS class, admin label, sub-labels, page names…) is kept as is. Writes need GF's own
 * permissions, and only the layout that created or imported a form (its form key, stored in the
 * form as `bfforms.owner`) may write to it.
 */
final class GfFormWriter implements FormWriter
{
    public const MIN_VERSION = '3.0';

    /** Element field kind → GF field type. */
    /** GF field settings that mean the same for every field type (kept when the kind changes). */
    private const GENERIC = ['adminLabel' => 1, 'description' => 1, 'descriptionPlacement' => 1, 'labelPlacement' => 1,
        'cssClass' => 1, 'visibility' => 1, 'conditionalLogic' => 1, 'errorMessage' => 1, 'inputName' => 1,
        'allowsPrepopulate' => 1, 'noDuplicates' => 1, 'personalDataExport' => 1, 'personalDataErase' => 1];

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

    /** Key of this plugin's data inside the GF form array (kept by GFAPI with the form). */
    private const META = 'bfforms';

    /** @var array<string, array<string, mixed>|null> */
    private array $cache = [];

    public function provider(): string
    {
        return 'gf';
    }

    public function label(): string
    {
        return 'Gravity Forms';
    }

    public function postsChoiceText(): bool
    {
        return false;
    }

    public function active(): bool
    {
        return $this->gf->version() !== null;
    }

    public function editUrl(string $formId): string
    {
        return ctype_digit($formId) ? admin_url('admin.php?page=gf_edit_forms&id=' . $formId) : '';
    }

    public function nameInputs(string $fieldId): array
    {
        // GF's name field: First is input .3, Last is .6.
        return [$fieldId . '.3', $fieldId . '.6'];
    }

    public function entriesUrl(string $formId): string
    {
        return ctype_digit($formId) ? admin_url('admin.php?page=gf_entries&id=' . $formId) : '';
    }

    public function __construct(private readonly GfFormGateway $gf) {}

    public function inputName(string $formId, string $fieldId): string
    {
        return $fieldId;
    }

    public function pages(): bool
    {
        return true;
    }

    public function kinds(): array
    {
        return array_values(Canvas::KINDS);
    }

    public function sync(string $formId, string $title, array $fields, string $owner): array
    {
        $version = $this->gf->version() ?? throw new \RuntimeException('bfforms: Gravity Forms is not active');
        // Builder-first supports Gravity Forms 3.x only (spec §15, user decision 2026-12-12).
        if (version_compare($version, self::MIN_VERSION, '<')) {
            throw new \RuntimeException(sprintf('bfforms: Gravity Forms %s or later is required to design forms in the builder (found %s)', self::MIN_VERSION, $version));
        }
        if ($owner === '') {
            throw new \RuntimeException('bfforms: the form has no key; save it again');
        }
        $form = ctype_digit($formId) ? $this->load($formId) : null;
        if ($form === null) {
            // GF's own permission, not only the builder's (edit_theme_options).
            if (!$this->gf->canCreate()) {
                throw new \RuntimeException('bfforms: you are not allowed to create Gravity Forms forms');
            }
            $formId = (string) $this->gf->add([
                'title' => $title !== '' ? $title : 'YOOtheme form ' . gmdate('Y-m-d H:i'),
                'fields' => [],
                'labelPlacement' => 'top_label',
                'descriptionPlacement' => 'below',
                'button' => ['type' => 'text', 'text' => 'Submit'],
                self::META => ['owner' => $owner],
            ]);
            $form = $this->load($formId) ?? throw new \RuntimeException("bfforms: Gravity Forms form {$formId} vanished after creation");
        } else {
            if (!$this->gf->canEdit()) {
                throw new \RuntimeException('bfforms: you are not allowed to edit Gravity Forms forms');
            }
            // Only the layout that created or imported the form writes to it: a layout carrying
            // another form's id (pasted JSON, another site's library) never rewrites that form.
            if (Value::text(Value::map($form[self::META] ?? [])['owner'] ?? '') !== $owner) {
                throw new \RuntimeException("bfforms: Gravity Forms form {$formId} is not linked to this layout; import it from Appearance → Forms to design it here");
            }
        }

        $existing = [];
        $pageFields = [];
        $nextId = 1;
        foreach (Value::maps($form['fields'] ?? []) as $f) {
            $nextId = max($nextId, Value::int($f['id']) + 1);
            if (($f['type'] ?? '') === 'page') {
                // Kept whole (label, buttons, conditional logic); only their place changes.
                $pageFields[] = $f;
            } else {
                $existing[Value::text($f['id'])] = $f;
            }
        }

        $out = [];
        $page = 1;
        $overwritten = [];
        foreach ($fields as ['node' => $node, 'page' => $fieldPage]) {
            while ($page < $fieldPage) {
                ++$page;
                $pageField = array_shift($pageFields) ?? ['type' => 'page', 'id' => $nextId++, 'label' => '',
                    'nextButton' => ['type' => 'text', 'text' => 'Next'], 'previousButton' => ['type' => 'text', 'text' => 'Previous']];
                $pageField['pageNumber'] = $page;
                $out[] = $pageField;
            }
            $props = $node->props;
            if (($node->type ?? '') === Canvas::NATIVE) {
                // Plugin field: the GF field moves with its element, untouched otherwise.
                $gfId = Value::text($props['field_id'] ?? '');
                if (!isset($existing[$gfId])) {
                    $node->props['sync_missing'] = true;
                    continue;
                }
                $field = $existing[$gfId];
                unset($existing[$gfId]);
                $field['pageNumber'] = $page;
                $out[] = $field;
                $node->props = ['label' => trim(strip_tags(Value::text($field['label'] ?? ''))), 'field_required' => !empty($field['isRequired']), 'plugin_type' => Value::text($field['type'] ?? '')] + $node->props;
                unset($node->props['sync_missing']);
                continue;
            }
            $kind = Value::text($props['field_kind'] ?? 'text');
            $type = self::TYPES[$kind] ?? 'text';
            $gfId = Value::text($props['field_id'] ?? '');
            $current = isset($existing[$gfId]) && ($existing[$gfId]['type'] ?? '') === $type ? $existing[$gfId] : null;
            $merged = Canvas::merge($props, $current !== null ? self::core($current) : []);
            $values = $merged['values'];
            foreach ($merged['conflicts'] as $key => $pair) {
                $overwritten[] = ['field' => Value::text($values['label'] ?? $gfId), 'option' => $key, 'plugin' => self::show($pair['plugin']), 'builder' => self::show($pair['builder'])];
            }
            if ($current === null && isset($existing[$gfId])) {
                // Kind changed in the builder: convert the GF field in place, so it keeps its id
                // (entries, merge tags, feeds and other fields' logic still point at it). Only
                // settings that mean the same for any type survive; the rest is rebuilt.
                $current = ['type' => $type, 'id' => (int) $gfId] + array_intersect_key($existing[$gfId], self::GENERIC);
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
            $node->props['field_id'] = Value::text($field['id']);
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
            // Page names, progress style and buttons set in GF stay; only the page count follows.
            $pagination = is_array($form['pagination'] ?? null) ? $form['pagination'] : ['type' => 'steps', 'display_progressbar_on_confirmation' => false];
            $names = array_values((array) ($pagination['pages'] ?? []));
            $pagination['pages'] = array_pad(array_slice($names, 0, $page), $page, '');
            $form['pagination'] = $pagination;
            $form['lastPageButton'] ??= ['type' => 'text', 'text' => 'Previous'];
        } else {
            unset($form['pagination'], $form['lastPageButton']);
        }

        $this->gf->update($form, (int) $formId);
        unset($this->cache[$formId]);

        return ['id' => $formId, 'unplaced' => $unplaced, 'overwritten' => $overwritten, 'notices' => []];
    }

    public function claim(string $formId, string $owner): void
    {
        $form = ctype_digit($formId) ? $this->load($formId) : null;
        if ($form === null) {
            throw new \RuntimeException("bfforms: Gravity Forms form {$formId} does not exist");
        }
        if (!$this->gf->canEdit()) {
            throw new \RuntimeException('bfforms: you are not allowed to edit Gravity Forms forms');
        }
        $form[self::META] = ['owner' => $owner] + (array) ($form[self::META] ?? []);
        $this->gf->update($form, (int) $formId);
        unset($this->cache[$formId]);
    }

    public function read(string $formId, string $fieldId, string $kind = ''): ?array
    {
        $form = $formId !== '' && $fieldId !== '' ? $this->load($formId) : null;
        foreach (Value::maps($form['fields'] ?? []) as $f) {
            if (Value::text($f['id']) === $fieldId) {
                return self::core($f);
            }
        }

        return null;
    }

    public function logic(string $formId, string $fieldId): ?array
    {
        $form = $formId !== '' && $fieldId !== '' ? $this->load($formId) : null;
        foreach (Value::maps($form['fields'] ?? []) as $f) {
            if (Value::text($f['id']) === $fieldId) {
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
            $op = is_array($rule) ? Value::text($rule['operator'] ?? '') : '';
            $source = is_array($rule) ? Value::text($rule['fieldId'] ?? '') : '';
            // Only rules on another field's value (not entry meta such as "created_by").
            if (!in_array($op, self::LOGIC_OPS, true) || !preg_match('/^\d+(\.\d+)?$/', $source)) {
                return null;
            }
            $rules[] = ['field' => $source, 'op' => $op, 'value' => Value::text($rule['value'] ?? '')];
        }

        return [
            'action' => ($logic['actionType'] ?? 'show') === 'hide' ? 'hide' : 'show',
            'match' => ($logic['logicType'] ?? 'all') === 'any' ? 'any' : 'all',
            'rules' => $rules,
        ];
    }

    public function forms(): array
    {
        // Import claims the form (a write): list nothing to a user who cannot edit GF forms.
        return $this->gf->canEdit() ? $this->gf->all() : [];
    }

    public function describe(string $formId): ?array
    {
        $form = $formId !== '' ? $this->load($formId) : null;
        if ($form === null) {
            return null;
        }
        $pages = [[]];
        foreach (Value::maps($form['fields'] ?? []) as $f) {
            if (($f['type'] ?? '') === 'page') {
                $pages[] = [];
            } else {
                $pages[array_key_last($pages)][] = self::describeField($f);
            }
        }

        return ['title' => Value::text($form['title'] ?? ''), 'pages' => $pages];
    }

    /**
     * @param array<string, mixed> $f GF field
     * @return array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type: string}
     */
    private static function describeField(array $f): array
    {
        $type = Value::text($f['type'] ?? '');

        return [
            'id' => Value::text($f['id']),
            'label' => trim(strip_tags(Value::text($f['label'] ?? ''))) ?: Value::text($f['id']),
            'required' => !empty($f['isRequired']),
            // Empty: a GF field type the builder does not model (becomes a Plugin field). A date
            // field is modelled as a date picker only: GF's dropdown/text dates post 3 inputs.
            'kind' => $type === 'date' && !in_array(Value::text($f['dateType'] ?? 'datepicker'), ['', 'datepicker'], true)
                ? ''
                : (string) (array_flip(self::TYPES)[$type] ?? ''),
            'core' => self::core($f),
            'type' => $type,
        ];
    }

    private static function extensions(string $list): string
    {
        return implode(',', array_values(array_unique(array_filter(array_map(
            static fn(string $e): string => ltrim(strtolower(trim($e)), '.'),
            explode(',', $list),
        )))));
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
            $this->cache[$formId] = ctype_digit($formId) ? $this->gf->get((int) $formId) : null;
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
        foreach (Value::maps($f['choices'] ?? []) as $c) {
            $text = Value::text($c['text'] ?? '');
            $value = Value::text($c['value'] ?? $text);
            $lines[] = $value === $text ? $text : "{$text}|{$value}";
        }

        return [
            'label' => ($f['type'] ?? '') === 'consent' ? Value::text($f['checkboxLabel'] ?? $f['label'] ?? '') : Value::text($f['label'] ?? ''),
            'field_required' => !empty($f['isRequired']),
            'field_placeholder' => Value::text($f['placeholder'] ?? ''),
            'field_choices_text' => implode("\n", $lines),
            'field_default' => ($f['type'] ?? '') === 'hidden' ? Value::text($f['defaultValue'] ?? '') : '',
            'field_accept_text' => ($f['type'] ?? '') === 'fileupload' ? Value::text($f['allowedExtensions'] ?? '') : '',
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
        $id = Value::int($field['id']);
        $label = Value::text($values['label'] ?? '');
        $field['isRequired'] = !empty($values['field_required']);

        if ($kind === 'consent') {
            $field['label'] = $field['label'] ?? 'Consent';
            $field['checkboxLabel'] = $label;
            // GF's own inputs stay once they exist (sub-labels set in GF).
            $field['inputs'] = is_array($field['inputs'] ?? null) ? $field['inputs'] : [
                ['id' => "{$id}.1", 'label' => 'Consent', 'name' => ''],
                ['id' => "{$id}.2", 'label' => 'Text', 'name' => '', 'isHidden' => true],
                ['id' => "{$id}.3", 'label' => 'Description', 'name' => '', 'isHidden' => true],
            ];

            return $field;
        }

        $field['label'] = $label;
        if ($kind === 'hidden') {
            $field['defaultValue'] = Value::text($values['field_default'] ?? '');

            return $field;
        }
        if ($kind === 'name') {
            // The element renders First (.3) and Last (.6). A new field gets GF's name field with
            // the other inputs hidden; an existing one keeps its inputs and sub-labels, with
            // First and Last made visible if GF hid them.
            if (($field['nameFormat'] ?? '') !== 'advanced' || !is_array($field['inputs'] ?? null)) {
                $field['nameFormat'] = 'advanced';
                $field['inputs'] = [
                    ['id' => "{$id}.2", 'label' => 'Prefix', 'name' => '', 'isHidden' => true],
                    ['id' => "{$id}.3", 'label' => 'First', 'name' => ''],
                    ['id' => "{$id}.4", 'label' => 'Middle', 'name' => '', 'isHidden' => true],
                    ['id' => "{$id}.6", 'label' => 'Last', 'name' => ''],
                    ['id' => "{$id}.8", 'label' => 'Suffix', 'name' => '', 'isHidden' => true],
                ];
            }
            $field['inputs'] = array_map(static function (array $input) use ($id): array {
                if (in_array(Value::text($input['id'] ?? ''), ["{$id}.3", "{$id}.6"], true) && !empty($input['isHidden'])) {
                    unset($input['isHidden']);
                }

                return $input;
            }, Value::maps($field['inputs']));

            return $field;
        }
        if ($kind === 'file') {
            // GF's own format: lower case, no dots, comma separated (unchanged when equivalent).
            $extensions = self::extensions(Value::text($values['field_accept_text'] ?? ''));
            if ($extensions !== self::extensions(Value::text($field['allowedExtensions'] ?? ''))) {
                $field['allowedExtensions'] = $extensions;
            }
            $field['maxFileSize'] = is_numeric($values['field_maxmb'] ?? null) ? (string) $values['field_maxmb'] : '';
            $field['multipleFiles'] = !empty($values['field_multiple']);
            $field['maxFiles'] = !empty($values['field_multiple']) && is_numeric($values['field_maxfiles'] ?? null) ? (string) $values['field_maxfiles'] : '';

            return $field;
        }
        if (in_array($kind, ['text', 'email', 'tel', 'url', 'textarea', 'number', 'select', 'date'], true)) {
            $field['placeholder'] = Value::text($values['field_placeholder'] ?? '');
        }
        if ($kind === 'tel') {
            $field['phoneFormat'] ??= 'international';
        }
        if ($kind === 'date') {
            $field['dateType'] ??= 'datepicker';
            $field['dateFormat'] ??= 'ymd_dash';
        }

        // Choices unchanged: keep GF's own arrays (price, pre-selection, inputs) untouched.
        $sameChoices = isset($field['choices']) && self::core($field)['field_choices_text'] === Value::text($values['field_choices_text'] ?? '');
        if (in_array($kind, ['select', 'radio', 'checkbox'], true) && !$sameChoices) {
            $choices = [];
            $valued = false;
            foreach (preg_split('/\R/', Value::text($values['field_choices_text'] ?? '')) ?: [] as $line) {
                if (trim($line) === '') {
                    continue;
                }
                [$text, $value] = array_pad(array_map('trim', explode('|', $line, 2)), 2, null);
                $value ??= $text;
                $valued = $valued || $value !== $text;
                $choices[] = ['text' => $text, 'value' => $value, 'isSelected' => false, 'price' => ''];
            }
            if ($kind === 'checkbox') {
                // Entries store a checkbox answer under its input id (id.N): a choice that still
                // exists (same value) keeps its input id, so old entries keep pointing at it. New
                // choices take the next free number; GF skips multiples of 10.
                $old = [];
                $max = 0;
                $inputsNow = array_values((array) ($field['inputs'] ?? []));
                foreach (array_values((array) ($field['choices'] ?? [])) as $i => $c) {
                    $input = $inputsNow[$i] ?? null;
                    if (is_array($c) && is_array($input) && preg_match('/^\d+\.(\d+)$/', Value::text($input['id'] ?? ''), $m)) {
                        $old[Value::text($c['value'] ?? $c['text'] ?? '')] ??= (int) $m[1];
                        $max = max($max, (int) $m[1]);
                    }
                }
                $inputs = [];
                $used = [];
                foreach ($choices as $c) {
                    $n = $old[$c['value']] ?? null;
                    if ($n === null || isset($used[$n])) {
                        do {
                            ++$max;
                        } while ($max % 10 === 0);
                        $n = $max;
                    }
                    $used[$n] = true;
                    $inputs[] = ['id' => "{$id}.{$n}", 'label' => $c['text'], 'name' => ''];
                }
                $field['inputs'] = $inputs;
            }
            $field['choices'] = $choices;
            $field['enableChoiceValue'] = $valued;
        }

        return $field;
    }
}
