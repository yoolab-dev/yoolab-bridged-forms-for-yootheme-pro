<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Wpforms;

use Bfforms\Value;
use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriter;

/**
 * Builder-first forms stored in WPForms (PoC, spec 0.4.0), through WPForms' own form handler
 * (WpformsFormGateway). Only the core keys of each field are written; every other key set in the
 * WPForms builder (description, CSS, limits, smart tags, conditional logic…) is kept as is. Writes
 * need WPForms' own permissions, and only the layout that created or imported a form (its form
 * key, in post meta `_bfforms_owner`) may write to it. Read from WPForms Pro 2.0.5.3.
 */
final class WpformsFormWriter implements FormWriter
{
    /** Element field kind → WPForms field type. */
    private const TYPES = [
        'text' => 'text',
        'email' => 'email',
        'tel' => 'phone',
        'url' => 'url',
        'textarea' => 'textarea',
        'number' => 'number',
        'select' => 'select',
        'radio' => 'radio',
        'checkbox' => 'checkbox',
        'consent' => 'gdpr-checkbox',
        'date' => 'date-time',
        'hidden' => 'hidden',
        'name' => 'name',
        'file' => 'file-upload',
    ];

    /** WPForms field types that exist in Pro only (spec 0.4.0 W-D7). */
    private const PRO_TYPES = ['phone', 'url', 'date-time', 'file-upload', 'hidden', 'pagebreak'];

    /** Keys that mean the same for every field type (kept when the kind changes). */
    private const GENERIC = ['description' => 1, 'css' => 1, 'label_hide' => 1, 'size' => 1,
        'conditional_logic' => 1, 'conditional_type' => 1, 'conditionals' => 1];

    /** WPForms rule operator → the browser's (bfforms-logic.js); anything else is not evaluated there. */
    private const LOGIC_OPS = ['==' => 'is', '!=' => 'isnot', '>' => '>', '<' => '<', 'c' => 'contains', '^' => 'starts_with', '~' => 'ends_with'];

    /** @var array<int|string, array{id: int, title: string, data: array<string, mixed>, owner: string}|null> */
    private array $cache = [];

    public function __construct(private readonly WpformsFormGateway $wpforms) {}

    public function provider(): string
    {
        return 'wpforms';
    }

    public function label(): string
    {
        return 'WPForms';
    }

    public function active(): bool
    {
        return $this->wpforms->version() !== null;
    }

    public function postsChoiceText(): bool
    {
        // WPForms' markup posts a choice's label (spec 0.4.0 W-D4).
        return true;
    }

    public function editUrl(string $formId): string
    {
        return ctype_digit($formId) ? admin_url('admin.php?page=wpforms-builder&view=fields&form_id=' . $formId) : '';
    }

    public function entriesUrl(string $formId): string
    {
        return ctype_digit($formId) && $this->wpforms->pro() ? admin_url('admin.php?page=wpforms-entries&view=list&form_id=' . $formId) : '';
    }

    public function nameInputs(string $fieldId): array
    {
        return [$fieldId . '.first', $fieldId . '.last'];
    }

    public function inputName(string $formId, string $fieldId): string
    {
        return $fieldId;
    }

    public function pages(): bool
    {
        return $this->wpforms->pro();
    }

    public function kinds(): array
    {
        $kinds = array_values(Canvas::KINDS);

        return $this->wpforms->pro() ? $kinds
            : array_values(array_filter($kinds, static fn(string $kind): bool => !in_array(self::TYPES[$kind], self::PRO_TYPES, true)));
    }

    public function sync(string $formId, string $title, array $fields, string $owner): array
    {
        if (!$this->active()) {
            throw new \RuntimeException('bfforms: WPForms is not active');
        }
        if ($owner === '') {
            throw new \RuntimeException('bfforms: the form has no key; save it again');
        }
        $this->refuseProOnly($fields);

        $form = ctype_digit($formId) ? $this->load($formId) : null;
        if ($form === null) {
            if (!$this->wpforms->canCreate()) {
                throw new \RuntimeException('bfforms: you are not allowed to create WPForms forms');
            }
            $formId = (string) $this->wpforms->create($title !== '' ? $title : 'YOOtheme form ' . gmdate('Y-m-d H:i'), $owner);
            unset($this->cache[$formId]);
            $form = $this->load($formId) ?? throw new \RuntimeException("bfforms: WPForms form {$formId} vanished after creation");
        } else {
            if (!$this->wpforms->canEdit((int) $formId)) {
                throw new \RuntimeException('bfforms: you are not allowed to edit WPForms forms');
            }
            // Only the layout that created or imported the form writes to it (same rule as GF/CF7).
            if ($form['owner'] !== $owner) {
                throw new \RuntimeException("bfforms: WPForms form {$formId} is not linked to this layout; import it from Appearance → Forms to design it here");
            }
        }

        $data = $form['data'];
        $existing = [];
        $breaks = [];
        $top = null;
        $bottom = null;
        $nextId = max(1, Value::int($data['field_id'] ?? 0));
        foreach (self::fieldList($data) as $f) {
            $nextId = max($nextId, Value::int($f['id']) + 1);
            if (($f['type'] ?? '') === 'pagebreak') {
                // Kept whole (title, buttons, progress settings); only their place changes.
                match (Value::text($f['position'] ?? '')) {
                    'top' => $top = $f,
                    'bottom' => $bottom = $f,
                    default => $breaks[] = $f,
                };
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
                $break = array_shift($breaks) ?? ['id' => (string) $nextId++, 'type' => 'pagebreak', 'title' => '', 'next' => 'Next', 'nav_align' => 'left'];
                $out[] = $break;
            }
            $props = $node->props;
            if (($node->type ?? '') === Canvas::NATIVE) {
                // Plugin field: the WPForms field moves with its element, untouched otherwise.
                $wfId = Value::text($props['field_id'] ?? '');
                if (!isset($existing[$wfId])) {
                    $node->props['sync_missing'] = true;
                    continue;
                }
                $field = $existing[$wfId];
                unset($existing[$wfId]);
                $out[] = $field;
                $node->props = ['label' => self::text(Value::text($field['label'] ?? '')), 'field_required' => self::required($field), 'plugin_type' => Value::text($field['type'] ?? '')] + $node->props;
                unset($node->props['sync_missing']);
                continue;
            }
            $kind = Value::text($props['field_kind'] ?? 'text');
            $type = self::TYPES[$kind] ?? 'text';
            $wfId = Value::text($props['field_id'] ?? '');
            $current = isset($existing[$wfId]) && self::fits($existing[$wfId], $type) ? $existing[$wfId] : null;
            $merged = Canvas::merge($props, $current !== null ? self::core($current) : []);
            $values = $merged['values'];
            foreach ($merged['conflicts'] as $key => $pair) {
                $overwritten[] = ['field' => Value::text($values['label'] ?? $wfId), 'option' => $key, 'plugin' => self::show($pair['plugin']), 'builder' => self::show($pair['builder'])];
            }
            if ($current === null && isset($existing[$wfId])) {
                // Kind changed in the builder: same id (entries, smart tags and other fields'
                // logic still point at it); only keys that mean the same for any type survive.
                $current = ['id' => $wfId, 'type' => $type] + array_intersect_key($existing[$wfId], self::GENERIC);
            }
            if ($current === null) {
                $current = ['id' => (string) $nextId++, 'type' => $type, 'size' => 'medium'];
            } else {
                unset($existing[$wfId]);
            }
            $field = self::apply($current, $values, $kind);
            $out[] = $field;

            // Back into the element: id, merged core values, snapshot of what WPForms now holds.
            $node->props['field_id'] = Value::text($field['id']);
            $synced = self::core($field);
            foreach (Canvas::CORE as $key) {
                $node->props[$key] = $synced[$key];
            }
            $node->props[Canvas::SNAPSHOT] = Canvas::encodeSnapshot($synced);
        }

        // Fields edited in WPForms with no element: kept on the last page so entries keep data.
        $unplaced = [];
        foreach ($existing as $f) {
            $out[] = $f;
            $unplaced[] = self::describeField($f);
        }
        if ($page > 1) {
            // A multi-page WPForms form opens with an optional top break (progress indicator) and
            // closes with a bottom one (the last page's Previous button).
            if ($top !== null) {
                array_unshift($out, $top);
            }
            $out[] = $bottom ?? ['id' => (string) $nextId++, 'type' => 'pagebreak', 'position' => 'bottom', 'prev_toggle' => '1', 'prev' => 'Previous'];
        }

        $data['fields'] = [];
        foreach ($out as $f) {
            $data['fields'][Value::text($f['id'])] = $f;
        }
        $data['field_id'] = (string) $nextId;
        $data['settings'] = (array) ($data['settings'] ?? []);
        if ($title !== '') {
            $data['settings']['form_title'] = $title;
        }

        $this->wpforms->update((int) $formId, $data);
        unset($this->cache[$formId]);

        return ['id' => $formId, 'unplaced' => $unplaced, 'overwritten' => $overwritten, 'notices' => []];
    }

    public function claim(string $formId, string $owner): void
    {
        if (!ctype_digit($formId) || $this->load($formId) === null) {
            throw new \RuntimeException("bfforms: WPForms form {$formId} does not exist");
        }
        if (!$this->wpforms->canEdit((int) $formId)) {
            throw new \RuntimeException('bfforms: you are not allowed to edit WPForms forms');
        }
        $this->wpforms->claim((int) $formId, $owner);
        unset($this->cache[$formId]);
    }

    public function read(string $formId, string $fieldId, string $kind = ''): ?array
    {
        $field = $this->field($formId, $fieldId);

        return $field !== null ? self::core($field) : null;
    }

    public function logic(string $formId, string $fieldId): ?array
    {
        $form = $formId !== '' ? $this->load($formId) : null;
        $field = $this->field($formId, $fieldId);

        return $form !== null && $field !== null ? self::logicOf($field, $form['data']) : null;
    }

    /**
     * WPForms conditional logic → the browser's rule (null: none, or not expressible there; WPForms
     * still applies it on submit). Rule groups are OR'ed, rules inside a group AND'ed: one group is
     * "all", groups of one rule each are "any". A rule on a choice field compares the choice key,
     * translated here to the label the browser posts.
     *
     * @param array<string, mixed> $field WPForms field
     * @param array<string, mixed> $data  the whole form data
     * @return array{action: 'show'|'hide', match: 'all'|'any', rules: list<array{field: string, op: string, value: string}>}|null
     */
    public static function logicOf(array $field, array $data): ?array
    {
        if (Value::text($field['conditional_logic'] ?? '') !== '1' || !is_array($field['conditionals'] ?? null)) {
            return null;
        }
        $groups = array_values(array_filter($field['conditionals'], static fn($g): bool => is_array($g) && $g !== []));
        if ($groups === []) {
            return null;
        }
        $single = count(array_filter($groups, static fn(array $g): bool => count($g) === 1)) === count($groups);
        if (count($groups) > 1 && !$single) {
            return null;
        }
        $byId = [];
        foreach (self::fieldList($data) as $f) {
            $byId[Value::text($f['id'])] = $f;
        }
        $rules = [];
        foreach ($groups as $group) {
            foreach ($group as $rule) {
                $op = is_array($rule) ? Value::text($rule['operator'] ?? '') : '';
                $source = is_array($rule) ? Value::text($rule['field'] ?? '') : '';
                if (!isset(self::LOGIC_OPS[$op]) || !isset($byId[$source])) {
                    return null;
                }
                $value = Value::text($rule['value'] ?? '');
                if (in_array(Value::text($byId[$source]['type'] ?? ''), ['select', 'radio', 'checkbox'], true)) {
                    $choice = Value::map($byId[$source]['choices'] ?? [])[$value] ?? null;
                    if (!is_array($choice)) {
                        return null;
                    }
                    $value = Value::text($choice['label'] ?? '');
                }
                $rules[] = ['field' => $source, 'op' => self::LOGIC_OPS[$op], 'value' => $value];
            }
        }

        return [
            'action' => ($field['conditional_type'] ?? 'show') === 'hide' ? 'hide' : 'show',
            'match' => count($groups) > 1 ? 'any' : 'all',
            'rules' => $rules,
        ];
    }

    public function forms(): array
    {
        return $this->wpforms->all();
    }

    public function describe(string $formId): ?array
    {
        $form = $formId !== '' ? $this->load($formId) : null;
        if ($form === null) {
            return null;
        }
        $pages = [[]];
        foreach (self::fieldList($form['data']) as $f) {
            if (($f['type'] ?? '') === 'pagebreak') {
                if (!in_array(Value::text($f['position'] ?? ''), ['top', 'bottom'], true)) {
                    $pages[] = [];
                }
            } else {
                $pages[array_key_last($pages)][] = self::describeField($f);
            }
        }

        return ['title' => $form['title'] !== '' ? $form['title'] : Value::text(Value::map($form['data']['settings'] ?? [])['form_title'] ?? ''), 'pages' => $pages];
    }

    /**
     * Refuses a save that needs WPForms Pro on WPForms Lite, before anything is written.
     *
     * @param list<array{node: object{props: array<string, mixed>}&\stdClass, page: int}> $fields
     */
    private function refuseProOnly(array $fields): void
    {
        if ($this->wpforms->pro()) {
            return;
        }
        $need = [];
        foreach ($fields as ['node' => $node, 'page' => $page]) {
            if ($page > 1) {
                $need['Page break'] = true;
            }
            $kind = Value::text($node->props['field_kind'] ?? '');
            if (($node->type ?? '') === Canvas::INPUT && in_array(self::TYPES[$kind], self::PRO_TYPES, true)) {
                $need[trim(Value::text($node->props['label'] ?? '')) ?: $kind] = true;
            }
        }
        if ($need !== []) {
            throw new \RuntimeException('bfforms: these fields need WPForms Pro: ' . implode(', ', array_keys($need)));
        }
    }

    /** @return array<string, mixed>|null */
    private function field(string $formId, string $fieldId): ?array
    {
        $form = $formId !== '' && $fieldId !== '' ? $this->load($formId) : null;
        foreach ($form !== null ? self::fieldList($form['data']) : [] as $f) {
            if (Value::text($f['id']) === $fieldId) {
                return $f;
            }
        }

        return null;
    }

    /** @return array{id: int, title: string, data: array<string, mixed>, owner: string}|null */
    private function load(string $formId): ?array
    {
        if (!array_key_exists($formId, $this->cache)) {
            $this->cache[$formId] = ctype_digit($formId) ? $this->wpforms->get((int) $formId) : null;
        }

        return $this->cache[$formId];
    }

    /**
     * @param array<string, mixed> $data
     * @return list<array<string, mixed>> fields in form order, each with a string id
     */
    private static function fieldList(array $data): array
    {
        $out = [];
        foreach (Value::maps($data['fields'] ?? []) as $key => $f) {
            $f['id'] = Value::text($f['id'] ?? $key);
            $out[] = $f;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $f WPForms field
     * @return array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type: string}
     */
    private static function describeField(array $f): array
    {
        return [
            'id' => Value::text($f['id']),
            'label' => self::text(Value::text($f['label'] ?? '')) ?: Value::text($f['id']),
            'required' => self::required($f),
            // Empty: not modelled by the builder (becomes a Plugin field, kept as is).
            'kind' => self::kindOf($f),
            'core' => self::core($f),
            'type' => Value::text($f['type'] ?? ''),
        ];
    }

    /**
     * The WPForms field can hold the element's kind as it is: same type, or a Name field in
     * WPForms' "simple" format (one input) under a Text element.
     *
     * @param array<string, mixed> $f
     */
    private static function fits(array $f, string $type): bool
    {
        return ($f['type'] ?? '') === $type || ($type === 'text' && self::simpleName($f));
    }

    /** @param array<string, mixed> $f */
    private static function simpleName(array $f): bool
    {
        return ($f['type'] ?? '') === 'name' && Value::text($f['format'] ?? '') === 'simple';
    }

    /** @param array<string, mixed> $f */
    private static function kindOf(array $f): string
    {
        if (self::simpleName($f)) {
            // One input: a Text element; the WPForms field stays a Name field.
            return 'text';
        }
        $type = Value::text($f['type'] ?? '');
        $kind = (string) (array_flip(self::TYPES)[$type] ?? '');
        $choices = is_array($f['choices'] ?? null) ? $f['choices'] : [];
        $unmodelled = match ($type) {
            // Choices from posts/terms, "show values", an "Other" choice: WPForms' own.
            'select', 'radio', 'checkbox' => !in_array(Value::text($f['dynamic_choices'] ?? ''), ['', '0'], true)
                || !in_array(Value::text($f['show_values'] ?? ''), ['', '0'], true)
                || array_filter($choices, static fn($c): bool => is_array($c) && !empty($c['other'])) !== []
                || ($type === 'select' && Value::text($f['multiple'] ?? '') === '1'),
            'email' => Value::text($f['confirmation'] ?? '') === '1',
            'date-time' => Value::text($f['format'] ?? 'date') !== 'date' || !in_array(Value::text($f['date_type'] ?? ''), ['', 'datepicker'], true),
            'name' => !in_array(Value::text($f['format'] ?? ''), ['first-last', 'first-middle-last'], true),
            default => false,
        };

        return $unmodelled ? '' : $kind;
    }

    /**
     * Core values as the element stores them.
     *
     * @param array<string, mixed> $f WPForms field
     * @return array<string, mixed>
     */
    private static function core(array $f): array
    {
        $type = Value::text($f['type'] ?? '');
        $choices = is_array($f['choices'] ?? null) ? array_filter($f['choices'], 'is_array') : [];
        $lines = [];
        if (in_array($type, ['select', 'radio', 'checkbox'], true)) {
            foreach ($choices as $c) {
                $text = Value::text($c['label'] ?? '');
                $value = Value::text($c['value'] ?? '');
                $lines[] = $value === '' || $value === $text ? $text : "{$text}|{$value}";
            }
        }
        $file = $type === 'file-upload';
        $multiple = $file && Value::text($f['style'] ?? '') === 'modern' && Value::int($f['max_file_number'] ?? 1) > 1;

        return [
            'label' => $type === 'gdpr-checkbox' ? Value::text(reset($choices)['label'] ?? $f['label'] ?? '') : Value::text($f['label'] ?? ''),
            'field_required' => self::required($f),
            'field_placeholder' => self::simpleName($f) ? Value::text($f['simple_placeholder'] ?? '')
                : (in_array($type, ['text', 'email', 'phone', 'url', 'textarea', 'number', 'select'], true) ? Value::text($f['placeholder'] ?? '') : ''),
            'field_choices_text' => implode("\n", $lines),
            'field_default' => $type === 'hidden' ? Value::text($f['default_value'] ?? '') : '',
            'field_accept_text' => $file ? self::extensions(Value::text($f['extensions'] ?? '')) : '',
            'field_maxmb' => $file && is_numeric($f['max_size'] ?? null) ? (string) $f['max_size'] : '',
            'field_multiple' => $multiple,
            'field_maxfiles' => $multiple ? (string) Value::int($f['max_file_number']) : '',
        ];
    }

    /**
     * Writes core values into a WPForms field; other keys stay untouched.
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function apply(array $field, array $values, string $kind): array
    {
        $label = Value::text($values['label'] ?? '');
        // WPForms stores a checked "Required" as '1' and an unchecked one as an absent key.
        if (!empty($values['field_required'])) {
            $field['required'] = '1';
        } else {
            unset($field['required']);
        }

        if ($kind === 'consent') {
            $field['label'] = Value::text($field['label'] ?? 'GDPR Agreement');
            $choices = Value::maps($field['choices'] ?? []);
            $first = array_key_first($choices) ?? 1;
            $field['choices'] = [$first => ['label' => $label] + ($choices[$first] ?? [])];

            return $field;
        }

        $field['label'] = $label;
        if ($kind === 'hidden') {
            $field['default_value'] = Value::text($values['field_default'] ?? '');

            return $field;
        }
        if ($kind === 'name') {
            // The element renders First and Last; WPForms' middle input stays when it is set.
            if (!in_array(Value::text($field['format'] ?? ''), ['first-last', 'first-middle-last'], true)) {
                $field['format'] = 'first-last';
            }

            return $field;
        }
        if ($kind === 'file') {
            $extensions = self::extensions(Value::text($values['field_accept_text'] ?? ''));
            if ($extensions !== self::extensions(Value::text($field['extensions'] ?? ''))) {
                $field['extensions'] = $extensions;
            }
            $field['max_size'] = is_numeric($values['field_maxmb'] ?? null) ? (string) $values['field_maxmb'] : '';
            if (!empty($values['field_multiple'])) {
                // Several files: WPForms' "modern" uploader (classic takes one).
                $field['style'] = 'modern';
                $field['max_file_number'] = is_numeric($values['field_maxfiles'] ?? null) && (int) $values['field_maxfiles'] > 1 ? (string) (int) $values['field_maxfiles'] : '10';
            } else {
                $field['style'] ??= 'classic';
                $field['max_file_number'] = '1';
            }

            return $field;
        }
        if (self::simpleName($field)) {
            $field['simple_placeholder'] = Value::text($values['field_placeholder'] ?? '');

            return $field;
        }
        if (in_array($kind, ['text', 'email', 'tel', 'url', 'textarea', 'number', 'select'], true)) {
            $field['placeholder'] = Value::text($values['field_placeholder'] ?? '');
        }
        if ($kind === 'tel') {
            $field['format'] ??= 'smart';
        }
        if ($kind === 'date') {
            $field['format'] = 'date';
            $field['date_type'] = 'datepicker';
            $field['date_format'] ??= 'm/d/Y';
        }

        if (in_array($kind, ['select', 'radio', 'checkbox'], true) && self::core($field)['field_choices_text'] !== Value::text($values['field_choices_text'] ?? '')) {
            // Choice keys are what WPForms' logic rules and entries point at: a choice whose label
            // still exists keeps its key and its other settings (image, icon, default); new
            // choices take the next free key.
            $old = [];
            $max = 0;
            foreach (is_array($field['choices'] ?? null) ? $field['choices'] : [] as $key => $c) {
                if (is_array($c)) {
                    $old[Value::text($c['label'] ?? '')] ??= [(int) $key, $c];
                    $max = max($max, (int) $key);
                }
            }
            $choices = [];
            foreach (preg_split('/\R/', Value::text($values['field_choices_text'] ?? '')) ?: [] as $line) {
                if (trim($line) === '') {
                    continue;
                }
                [$text, $value] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
                [$key, $prior] = $old[$text] ?? [null, []];
                if ($key === null || isset($choices[$key])) {
                    $key = ++$max;
                    $prior = ['image' => '', 'icon' => '', 'icon_style' => ''];
                }
                $choices[$key] = ['label' => $text, 'value' => $value] + $prior;
            }
            $field['choices'] = $choices;
        }

        return $field;
    }

    /** @param array<string, mixed> $f */
    private static function required(array $f): bool
    {
        return Value::text($f['required'] ?? '') === '1';
    }

    private static function extensions(string $list): string
    {
        return implode(',', array_values(array_unique(array_filter(array_map(
            static fn(string $e): string => ltrim(strtolower(trim($e)), '.'),
            explode(',', $list),
        )))));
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
}
