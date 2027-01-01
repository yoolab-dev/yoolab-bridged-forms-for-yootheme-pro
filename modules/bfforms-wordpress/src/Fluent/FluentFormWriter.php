<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Fluent;

use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormAdvisor;
use Bfforms\Builder\FormWriter;
use Bfforms\Value;

/**
 * Builder-first forms stored in Fluent Forms (the free edition, 7.0 and newer), through the services its own editor uses
 * (FluentFormGateway). Only the core keys of each field are written; every other key set in Fluent Forms (messages, help
 * texts, limits, conditional logic…) is kept as is, and so are containers, section breaks and everything else that is no
 * field. Writes need Fluent Forms' own permission, and only the layout that created or imported a form (its form key, in
 * Fluent Forms' form meta `_bfforms_owner`) may write to it. Read from Fluent Forms 7.0.1.
 *
 * A field is known by its name (`email`), which its entries, mails and conditions use too.
 */
final class FluentFormWriter implements FormWriter, FormAdvisor
{
    /** Element field kind → Fluent Forms element. Phone and uploads belong to Fluent Forms Pro. */
    private const TYPES = [
        'text' => 'input_text',
        'email' => 'input_email',
        'url' => 'input_url',
        'textarea' => 'textarea',
        'number' => 'input_number',
        'select' => 'select',
        'radio' => 'input_radio',
        'checkbox' => 'input_checkbox',
        'consent' => 'gdpr_agreement',
        'date' => 'input_date',
        'name' => 'input_name',
        'hidden' => 'input_hidden',
    ];

    private const CHOICES = ['select', 'input_radio', 'input_checkbox'];

    /** Settings that mean the same for every element (kept when the kind changes). */
    private const GENERIC = ['container_class' => 1, 'label_placement' => 1, 'help_message' => 1, 'admin_field_label' => 1, 'conditional_logics' => 1];

    /** Fluent Forms' condition operator → the browser's (bfforms-logic.js); anything else is not evaluated there. */
    private const LOGIC_OPS = ['=' => 'is', '!=' => 'isnot', '>' => '>', '<' => '<', 'contains' => 'contains', 'startsWith' => 'starts_with', 'endsWith' => 'ends_with'];

    /** @var array<int|string, array{id: int, title: string, data: array<string, mixed>, owner: string, problem: string}|null> */
    private array $cache = [];

    public function __construct(private readonly FluentFormGateway $fluent) {}

    public function provider(): string
    {
        return 'fluentform';
    }

    public function label(): string
    {
        return 'Fluent Forms';
    }

    public function active(): bool
    {
        return FluentForm::usable($this->fluent->version());
    }

    /** What to do about a Fluent Forms that is installed but too old to be used ('' = nothing). */
    public function outdated(): string
    {
        $version = $this->fluent->version();

        return $version === null || FluentForm::usable($version) ? ''
            : sprintf('Fluent Forms %s is too old: update it to %s or newer, which closes known security holes. Until then visitors see no form of it.', $version, FluentSource::MIN_VERSION);
    }

    public function postsChoiceText(): bool
    {
        // Fluent Forms accepts a choice's value only.
        return false;
    }

    public function editUrl(string $formId): string
    {
        return ctype_digit($formId) ? admin_url('admin.php?page=fluent_forms&route=editor&form_id=' . $formId) : '';
    }

    public function entriesUrl(string $formId): string
    {
        return ctype_digit($formId) ? admin_url('admin.php?page=fluent_forms&route=entries&form_id=' . $formId) : '';
    }

    public function nameInputs(string $fieldId): array
    {
        return [$fieldId . '.first_name', $fieldId . '.last_name'];
    }

    public function inputName(string $formId, string $fieldId): string
    {
        return $fieldId;
    }

    public function pages(): bool
    {
        return false;
    }

    public function kinds(): array
    {
        return array_values(array_filter(Canvas::KINDS, static fn(string $kind): bool => isset(self::TYPES[$kind])));
    }

    public function advice(string $formId): array
    {
        $old = $this->outdated();
        if ($old !== '') {
            return [['text' => $old, 'link' => 'Open Plugins', 'url' => admin_url('plugins.php')]];
        }
        $form = $this->load($formId);
        if ($form === null) {
            return [];
        }
        $out = [];
        if ($form['problem'] !== '') {
            $out[] = ['text' => $form['problem'], 'link' => 'Open in Fluent Forms', 'url' => $this->editUrl($formId)];
        }
        $empty = array_filter(FluentForm::flat(Value::maps($form['data']['fields'] ?? [])), static fn(array $f): bool => FluentForm::isCode(FluentForm::attribute($f, 'value')));
        if ($empty !== []) {
            $out[] = [
                'text' => 'Fluent Forms fills these in when it shows its own form; in this one they start empty: ' . implode(', ', array_map(static fn(array $f): string => self::labelOf($f) ?: self::nameOf($f), $empty)),
                'link' => 'Open in Fluent Forms',
                'url' => $this->editUrl($formId),
            ];
        }
        if (!$this->fluent->mails((int) $formId)) {
            $out[] = [
                'text' => 'Nobody gets an email when this form is sent: its notifications are off, as in every new Fluent Forms form. What visitors send is kept in Fluent Forms.',
                'link' => 'Switch a notification on',
                'url' => admin_url('admin.php?page=fluent_forms&route=settings&sub_route=form_settings&form_id=' . $formId . '#/email-settings'),
            ];
        }

        return $out;
    }

    public function sync(string $formId, string $title, array $fields, string $owner): array
    {
        if (!$this->active()) {
            throw new \RuntimeException('bfforms: ' . ($this->outdated() ?: 'Fluent Forms is not active'));
        }
        if ($owner === '') {
            throw new \RuntimeException('bfforms: the form has no key; save it again');
        }
        self::refusePro($fields);

        $form = $this->load($formId);
        if ($form === null) {
            if (!$this->fluent->canCreate()) {
                throw new \RuntimeException('bfforms: you are not allowed to create Fluent Forms forms');
            }
            $formId = (string) $this->fluent->create($owner);
            unset($this->cache[$formId]);
            $form = $this->load($formId) ?? throw new \RuntimeException("bfforms: Fluent Forms form {$formId} vanished after creation");
            $title = $title !== '' ? $title : 'YOOtheme form ' . gmdate('Y-m-d H:i');
        } else {
            if (!$this->fluent->canEdit((int) $formId)) {
                throw new \RuntimeException('bfforms: you are not allowed to edit Fluent Forms forms');
            }
            // Only the layout that created or imported the form writes to it (same rule as the other plugins).
            if ($form['owner'] !== $owner) {
                throw new \RuntimeException("bfforms: Fluent Forms form {$formId} is not linked to this layout; import it from Appearance → Forms to design it here");
            }
        }

        $data = $form['data'];
        [$blocks, $home, $tail] = self::blocks(Value::maps($data['fields'] ?? []));
        $stored = [];
        foreach (FluentForm::flat(Value::maps($data['fields'] ?? [])) as $f) {
            if (self::nameOf($f) !== '') {
                $stored[self::nameOf($f)] = $f;
            }
        }
        $left = $stored;
        $taken = array_change_key_case(array_map(static fn(): bool => true, $stored));
        $order = [];
        $overwritten = [];
        $written = [];
        foreach ($fields as ['node' => $node]) {
            $props = $node->props;
            $name = Value::text($props['field_id'] ?? '');
            $here = isset($left[$name]);
            unset($left[$name]);
            if (($node->type ?? '') === Canvas::NATIVE) {
                // Plugin field: it moves with its element, untouched otherwise.
                if (!$here) {
                    $node->props['sync_missing'] = true;
                    continue;
                }
            } else {
                $kind = Value::text($props['field_kind'] ?? 'text');
                $current = $here ? $stored[$name] : null;
                $same = $current !== null && self::fits($current, $kind);
                $merged = Canvas::merge($props, $same ? self::core($current) : []);
                foreach ($merged['conflicts'] as $key => $pair) {
                    $overwritten[] = ['field' => Value::text($merged['values']['label'] ?? $name), 'option' => $key, 'plugin' => self::show($pair['plugin']), 'builder' => self::show($pair['builder'])];
                }
                if (!$same) {
                    $new = $this->fluent->element(self::TYPES[$kind]);
                    if ($current === null) {
                        $name = self::newName($kind, Value::text($merged['values']['label'] ?? ''), $taken);
                        $taken[$name] = true;
                        $new['uniqElKey'] = 'el_' . bin2hex(random_bytes(7));
                    } else {
                        // Kind changed in the builder: same name (entries, mails and other fields' conditions still
                        // point at it); only settings that mean the same for any element survive.
                        $new['uniqElKey'] = $current['uniqElKey'] ?? 'el_' . bin2hex(random_bytes(7));
                        $new['settings'] = array_intersect_key(FluentForm::settings($current), self::GENERIC) + FluentForm::settings($new);
                    }
                    $new['attributes'] = ['name' => $name] + Value::map($new['attributes'] ?? []);
                    $current = $new;
                }
                $stored[$name] = self::apply($current, $merged['values'], $kind);
            }
            $written[] = [$node, Value::text($stored[$name]['uniqElKey'] ?? ''), $name];
            $order[] = $home[$name] ?? $name;
        }

        $out = [];
        foreach ([...$order, ...array_keys($blocks)] as $slot) {
            if (is_string($slot)) {
                $out[] = $stored[$slot];
            } elseif (isset($blocks[$slot])) {
                // A container comes once, with all its fields, where the layout has the first of them.
                array_push($out, ...$blocks[$slot]['lead'], ...[self::filled($blocks[$slot]['item'], $stored)]);
                unset($blocks[$slot]);
            }
        }
        $data['fields'] = [...$out, ...$tail];

        $this->fluent->update((int) $formId, $title !== '' ? $title : $form['title'], $data);
        unset($this->cache[$formId]);

        // Back into the elements, from what Fluent Forms holds now: it cleans names and labels for some users.
        $now = [];
        foreach (FluentForm::flat(Value::maps($this->load($formId)['data']['fields'] ?? [])) as $f) {
            $now[self::nameOf($f)] = $f;
            $now['#' . Value::text($f['uniqElKey'] ?? '')] = $f;
        }
        foreach ($written as [$node, $key, $name]) {
            $f = ($key !== '' ? $now['#' . $key] ?? null : null) ?? $now[$name] ?? $stored[$name];
            $node->props['field_id'] = self::nameOf($f);
            if (($node->type ?? '') === Canvas::NATIVE) {
                $about = self::describeField($f);
                $node->props = ['label' => $about['label'], 'field_required' => $about['required'], 'plugin_type' => $about['type']] + $node->props;
                unset($node->props['sync_missing']);
                continue;
            }
            $synced = self::core($f);
            foreach (Canvas::CORE as $key) {
                $node->props[$key] = $synced[$key];
            }
            $node->props[Canvas::SNAPSHOT] = Canvas::encodeSnapshot($synced);
        }

        return ['id' => $formId, 'unplaced' => array_map(self::describeField(...), array_values($left)), 'overwritten' => $overwritten, 'notices' => []];
    }

    public function claim(string $formId, string $owner): void
    {
        $form = $this->load($formId);
        if ($form === null) {
            throw new \RuntimeException("bfforms: Fluent Forms form {$formId} does not exist");
        }
        if (!$this->fluent->canEdit((int) $formId)) {
            throw new \RuntimeException('bfforms: you are not allowed to edit Fluent Forms forms');
        }
        $this->fluent->claim((int) $formId, $owner);
        unset($this->cache[$formId]);
    }

    public function read(string $formId, string $fieldId, string $kind = ''): ?array
    {
        $field = $this->find($formId, $fieldId)[0] ?? null;

        return $field !== null ? self::core($field) : null;
    }

    /**
     * Fluent Forms' conditions → the browser's rule (null: none, or not expressible there; Fluent Forms still applies
     * them on submit, where a hidden field is neither checked nor stored). A field in a container also obeys the
     * container's conditions.
     */
    public function logic(string $formId, string $fieldId): ?array
    {
        $found = $this->find($formId, $fieldId);
        if ($found === null) {
            return null;
        }
        $byName = [];
        foreach (FluentForm::flat(Value::maps($this->load($formId)['data']['fields'] ?? [])) as $f) {
            $byName[self::nameOf($f)] = $f;
        }
        $sets = [];
        foreach ($found[1] as $element) {
            $set = self::rules(Value::map(FluentForm::settings($element)['conditional_logics'] ?? []), $byName);
            if ($set === null) {
                return null;
            }
            if ($set['rules'] !== []) {
                $sets[] = $set;
            }
        }
        if (count($sets) > 1 && array_filter($sets, static fn(array $s): bool => $s['match'] === 'any' && count($s['rules']) > 1) !== []) {
            return null;
        }

        return $sets === [] ? null : ['action' => 'show', 'match' => count($sets) > 1 ? 'all' : $sets[0]['match'], 'rules' => array_merge(...array_column($sets, 'rules'))];
    }

    public function forms(): array
    {
        return $this->active() ? $this->fluent->all() : [];
    }

    public function describe(string $formId): ?array
    {
        $form = $this->load($formId);
        if ($form === null) {
            return null;
        }
        $fields = array_filter(FluentForm::flat(Value::maps($form['data']['fields'] ?? [])), static fn(array $f): bool => self::nameOf($f) !== '');

        return ['title' => $form['title'], 'pages' => [array_map(self::describeField(...), array_values($fields))]];
    }

    /**
     * Refuses a save that needs Fluent Forms Pro, before anything is written.
     *
     * @param list<array{node: object{props: array<string, mixed>}&\stdClass, page: int}> $fields
     */
    private static function refusePro(array $fields): void
    {
        $need = [];
        foreach ($fields as ['node' => $node, 'page' => $page]) {
            if ($page > 1) {
                $need['Page break'] = true;
            }
            $kind = Value::text($node->props['field_kind'] ?? 'text');
            if (($node->type ?? '') === Canvas::INPUT && !isset(self::TYPES[$kind])) {
                $need[trim(Value::text($node->props['label'] ?? '')) ?: $kind] = true;
            }
        }
        if ($need !== []) {
            throw new \RuntimeException('bfforms: the free Fluent Forms cannot store these: ' . implode(', ', array_keys($need)));
        }
    }

    /**
     * @return array{id: int, title: string, data: array<string, mixed>, owner: string, problem: string}|null
     */
    private function load(string $formId): ?array
    {
        if (!array_key_exists($formId, $this->cache)) {
            $this->cache[$formId] = ctype_digit($formId) && $this->active() ? $this->fluent->get((int) $formId) : null;
        }

        return $this->cache[$formId];
    }

    /**
     * One field, and the elements whose conditions decide about it: the containers around it and itself.
     *
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}|null
     */
    private function find(string $formId, string $name): ?array
    {
        return $name !== '' ? self::within(Value::maps($this->load($formId)['data']['fields'] ?? []), $name) : null;
    }

    /**
     * @param array<array<string, mixed>> $elements
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}|null
     */
    private static function within(array $elements, string $name): ?array
    {
        foreach ($elements as $element) {
            if (FluentForm::element($element) !== 'container') {
                if (self::nameOf($element) === $name) {
                    return [$element, [$element]];
                }
                continue;
            }
            foreach (Value::maps($element['columns'] ?? []) as $column) {
                $found = self::within(Value::maps($column['fields'] ?? []), $name);
                if ($found !== null) {
                    return [$found[0], [$element, ...$found[1]]];
                }
            }
        }

        return null;
    }

    /**
     * The form's top level, cut before each field and each container with fields. What is no field (a section break, a
     * text, a captcha) belongs to the one after it, and moves with it.
     *
     * @param array<array<string, mixed>> $elements
     * @return array{0: array<int, array{lead: list<array<string, mixed>>, item: array<string, mixed>}>, 1: array<string, int>, 2: list<array<string, mixed>>}
     *         blocks, field name => its block, what comes after the last block
     */
    private static function blocks(array $elements): array
    {
        $blocks = [];
        $home = [];
        $lead = [];
        foreach ($elements as $element) {
            $names = array_filter(array_map(self::nameOf(...), FluentForm::flat([$element])), static fn(string $n): bool => $n !== '');
            if ($names === []) {
                $lead[] = $element;
                continue;
            }
            foreach ($names as $name) {
                $home[$name] = count($blocks);
            }
            $blocks[] = ['lead' => $lead, 'item' => $element];
            $lead = [];
        }

        return [$blocks, $home, $lead];
    }

    /**
     * The element with its fields as they are now.
     *
     * @param array<string, mixed> $element
     * @param array<string, array<string, mixed>> $stored
     * @return array<string, mixed>
     */
    private static function filled(array $element, array $stored): array
    {
        if (FluentForm::element($element) !== 'container') {
            return $stored[self::nameOf($element)] ?? $element;
        }
        $element['columns'] = array_map(static function (array $column) use ($stored): array {
            $column['fields'] = array_map(static fn(array $f): array => self::filled($f, $stored), array_values(Value::maps($column['fields'] ?? [])));

            return $column;
        }, array_values(Value::maps($element['columns'] ?? [])));

        return $element;
    }

    /**
     * The name of a field; '' for what is none, a captcha included (its "name" is that of its answer).
     *
     * @param array<string, mixed> $f
     */
    private static function nameOf(array $f): string
    {
        return in_array(FluentForm::name($f), FluentAdapter::CAPTCHA_KEYS, true) ? '' : FluentForm::name($f);
    }

    /**
     * @param array<string, mixed> $f Fluent Forms field
     * @return array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type: string}
     */
    private static function describeField(array $f): array
    {
        return [
            'id' => self::nameOf($f),
            'label' => self::labelOf($f) ?: self::nameOf($f),
            'required' => self::required($f),
            // Empty: not modelled by the builder (becomes a Plugin field, kept as is).
            'kind' => self::kindOf($f),
            'core' => self::core($f),
            'type' => FluentForm::element($f),
        ];
    }

    /** @param array<string, mixed> $f */
    private static function fits(array $f, string $kind): bool
    {
        $element = FluentForm::element($f);

        return $element === self::TYPES[$kind] || ($kind === 'consent' && in_array($element, FluentForm::CONSENT, true));
    }

    /** @param array<string, mixed> $f */
    private static function kindOf(array $f): string
    {
        $element = FluentForm::element($f);
        $unmodelled = match ($element) {
            'select', 'input_radio', 'input_checkbox' => FluentForm::hasOther($f) || FluentForm::grouped($f) || ($element === 'select' && FluentForm::multiple($f)),
            'input_date' => FluentForm::hasTime($f),
            'input_number' => FluentForm::scriptedNumber($f),
            // Filled in by Fluent Forms when it shows the form.
            'input_hidden' => FluentForm::isCode(FluentForm::attribute($f, 'value')),
            'gdpr_agreement', 'terms_and_condition' => !FluentForm::yes(FluentForm::settings($f)['has_checkbox'] ?? true),
            // The element shows First and Last: a form that hides one, or asks for a middle name, keeps its own.
            'input_name' => !isset(FluentForm::nameParts($f)['first_name'], FluentForm::nameParts($f)['last_name']) || FluentForm::required(FluentForm::nameParts($f)['middle_name'] ?? []),
            default => false,
        };
        if ($unmodelled) {
            return '';
        }

        return in_array($element, FluentForm::CONSENT, true) ? 'consent' : (string) (array_flip(self::TYPES)[$element] ?? '');
    }

    /**
     * Core values as the element stores them. Labels are text there, and HTML in Fluent Forms.
     *
     * @param array<string, mixed> $f Fluent Forms field
     * @return array<string, mixed>
     */
    private static function core(array $f): array
    {
        $element = FluentForm::element($f);

        return [
            'label' => self::labelOf($f),
            'field_required' => self::required($f),
            'field_placeholder' => match ($element) {
                'select' => FluentForm::setting($f, 'placeholder'),
                'input_text', 'input_email', 'input_url', 'textarea', 'input_number' => FluentForm::attribute($f, 'placeholder'),
                default => '',
            },
            'field_choices_text' => in_array($element, self::CHOICES, true) ? self::choicesText($f) : '',
            'field_default' => $element === 'input_hidden' ? FluentForm::attribute($f, 'value') : '',
            'field_accept_text' => '',
            'field_maxmb' => '',
            'field_multiple' => false,
            'field_maxfiles' => '',
        ];
    }

    /**
     * Where an element keeps the text the builder calls its label.
     *
     * @param array<string, mixed> $f
     */
    private static function labelKey(array $f): string
    {
        return match (FluentForm::element($f)) {
            'gdpr_agreement', 'terms_and_condition' => 'tnc_html',
            'input_name', 'input_hidden' => 'admin_field_label',
            default => 'label',
        };
    }

    /** @param array<string, mixed> $f */
    private static function labelOf(array $f): string
    {
        return FluentForm::text(FluentForm::setting($f, self::labelKey($f)));
    }

    /**
     * A Name element is required as a whole: First and Last.
     *
     * @param array<string, mixed> $f
     */
    private static function required(array $f): bool
    {
        if (FluentForm::element($f) !== 'input_name') {
            return FluentForm::required($f);
        }
        $parts = array_intersect_key(FluentForm::nameParts($f), ['first_name' => 1, 'last_name' => 1]);

        return $parts !== [] && array_filter($parts, static fn(array $part): bool => !FluentForm::required($part)) === [];
    }

    /** @param array<string, mixed> $f */
    private static function choicesText(array $f): string
    {
        return implode("\n", array_map(static function (array $c): string {
            $value = Value::text($c['value'] ?? '');
            $text = FluentForm::text(Value::text($c['label'] ?? '')) ?: $value;

            return $value === '' || $value === $text ? $text : "{$text}|{$value}";
        }, FluentForm::choices($f)));
    }

    /**
     * Writes core values into a Fluent Forms field. Only what differs is written, so a label with a link, a message of its
     * own or a last name that may stay empty survive as long as the builder says nothing else.
     *
     * @param array<string, mixed> $f
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function apply(array $f, array $values, string $kind): array
    {
        $settings = FluentForm::settings($f);
        $attributes = Value::map($f['attributes'] ?? []);
        $label = trim(Value::text($values['label'] ?? ''));
        if ($label !== self::labelOf($f)) {
            $settings[self::labelKey($f)] = FluentForm::html($label);
        }
        if (in_array($kind, ['text', 'email', 'url', 'textarea', 'number'], true)) {
            $attributes['placeholder'] = Value::text($values['field_placeholder'] ?? '');
        } elseif ($kind === 'select') {
            $settings['placeholder'] = Value::text($values['field_placeholder'] ?? '');
        } elseif ($kind === 'hidden') {
            $attributes['value'] = Value::text($values['field_default'] ?? '');
        }
        if (in_array($kind, ['select', 'radio', 'checkbox'], true) && self::choicesText($f) !== trim(str_replace("\r\n", "\n", Value::text($values['field_choices_text'] ?? '')))) {
            $settings['advanced_options'] = self::newChoices(FluentForm::choices($f), Value::text($values['field_choices_text'] ?? ''));
        }
        $f['settings'] = $settings;
        $f['attributes'] = $attributes;

        $required = !empty($values['field_required']);
        if ($kind === 'hidden' || $required === self::required($f)) {
            return $f;
        }
        if ($kind !== 'name') {
            return self::withRequired($f, $required);
        }
        $parts = Value::maps($f['fields'] ?? []);
        foreach (['first_name', 'last_name'] as $part) {
            if (isset($parts[$part])) {
                $parts[$part] = self::withRequired(Value::map($parts[$part]), $required);
            }
        }
        $f['fields'] = $parts;

        return $f;
    }

    /**
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function withRequired(array $f, bool $required): array
    {
        $settings = FluentForm::settings($f);
        $rules = Value::map($settings['validation_rules'] ?? []);
        // `global`: the message set for the whole site in Fluent Forms.
        $rules['required'] = ['value' => $required] + Value::map($rules['required'] ?? []) + ['message' => 'This field is required', 'global' => true];
        $f['settings'] = ['validation_rules' => $rules] + $settings;

        return $f;
    }

    /**
     * A choice that is still there keeps its other settings (image, value for calculations).
     *
     * @param list<array<string, mixed>> $old
     * @return list<array<string, mixed>>
     */
    private static function newChoices(array $old, string $lines): array
    {
        $byValue = [];
        foreach ($old as $c) {
            $byValue[Value::text($c['value'] ?? '')] ??= $c;
        }
        $choices = [];
        foreach (preg_split('/\R/', $lines) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            [$text, $value] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            $value = $value !== '' ? $value : $text;
            $prior = $byValue[$value] ?? ['calc_value' => '', 'image' => ''];
            $same = FluentForm::text(Value::text($prior['label'] ?? '')) === $text;
            $choices[] = ($same ? [] : ['label' => FluentForm::html($text)]) + ['value' => $value] + $prior;
        }

        return $choices;
    }

    /**
     * A field name from a label: `your_company`, unique in the form. The first Name and Email fields get the names Fluent
     * Forms gives them, which its standard mail uses.
     *
     * @param array<string, true> $taken lower-case names in use
     */
    private static function newName(string $kind, string $label, array $taken): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label) : $label;
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($ascii)), '_');
        $slug = trim(substr($slug, 0, 40), '_');
        if ($slug === '' || !ctype_alpha($slug[0])) {
            $slug = 'field' . ($slug !== '' ? '_' . $slug : '');
        }
        $usual = ['name' => 'names', 'email' => 'email'][$kind] ?? '';
        if ($usual !== '' && !isset($taken[$usual])) {
            return $usual;
        }
        $name = $slug;
        for ($i = 2; isset($taken[$name]); ++$i) {
            $name = "{$slug}_{$i}";
        }

        return $name;
    }

    /**
     * One element's conditions as the browser's rules; null when it cannot evaluate them. In groups, one group or the
     * other has to hold, and in it every rule.
     *
     * @param array<string, mixed> $logic
     * @param array<string, array<string, mixed>> $byName
     * @return array{match: 'all'|'any', rules: list<array{field: string, op: string, value: string, exact: bool}>}|null
     */
    private static function rules(array $logic, array $byName): ?array
    {
        if (!FluentForm::yes($logic['status'] ?? false)) {
            return ['match' => 'all', 'rules' => []];
        }
        $match = Value::text($logic['type'] ?? 'any') === 'any' ? 'any' : 'all';
        $conditions = Value::maps($logic['conditions'] ?? []);
        if (Value::text($logic['type'] ?? '') === 'group') {
            $groups = array_values(array_filter(array_map(static fn(array $g): array => Value::maps($g['rules'] ?? []), Value::maps($logic['condition_groups'] ?? []))));
            $single = array_filter($groups, static fn(array $g): bool => count($g) > 1) === [];
            if (count($groups) > 1 && !$single) {
                return null;
            }
            $match = count($groups) > 1 ? 'any' : 'all';
            $conditions = array_merge(...$groups);
        }
        $rules = [];
        foreach ($conditions as $condition) {
            $operator = Value::text($condition['operator'] ?? '');
            $source = Value::text($condition['field'] ?? '');
            if ($operator === '' || $source === '') {
                continue; // Unfinished in its editor: Fluent Forms passes over it too.
            }
            $rule = self::ruleOf($operator, $source, $condition, $byName);
            if ($rule === null) {
                return null;
            }
            $rules[] = $rule;
        }

        return ['match' => $match, 'rules' => $rules];
    }

    /**
     * @param array<string, mixed> $condition
     * @param array<string, array<string, mixed>> $byName
     * @return array{field: string, op: string, value: string, exact: bool}|null
     */
    private static function ruleOf(string $operator, string $source, array $condition, array $byName): ?array
    {
        // An input of a Name field: `names[first_name]`, posted by the bridge as `names.first_name`.
        $field = str_replace(['[', ']'], ['.', ''], $source);
        $element = $byName[explode('.', $field)[0]] ?? null;
        $raw = $condition['value'] ?? '';
        $value = Value::text($raw);
        if ($element === null || !isset(self::LOGIC_OPS[$operator]) || is_array($raw) || FluentForm::isCode($value)
            || Value::text($condition['numeric_formatter'] ?? '') !== '' || FluentForm::element($element) === 'input_date'
            || (in_array($operator, ['<', '>'], true) && !is_numeric($value))) {
            return null;
        }
        if (in_array(FluentForm::element($element), FluentForm::CONSENT, true)) {
            // Ticked is "on" in Fluent Forms, "1" in the bridge's form.
            if ($value !== 'on' || !in_array($operator, ['=', '!='], true)) {
                return null;
            }
            $value = '1';
        }

        // Fluent Forms tells "Yes" from "yes".
        return ['field' => $field, 'op' => self::LOGIC_OPS[$operator], 'value' => $value, 'exact' => true];
    }

    private static function show(mixed $v): string
    {
        if (is_bool($v)) {
            return $v ? 'yes' : 'no';
        }

        return is_scalar($v) ? (string) $v : '';
    }
}
