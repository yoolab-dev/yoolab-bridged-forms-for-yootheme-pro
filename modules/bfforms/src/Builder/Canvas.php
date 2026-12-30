<?php

declare(strict_types=1);

namespace Bfforms\Builder;

use Bfforms\Value;

/**
 * Builder-first forms (PoC): the form is a builder layout (a fragment container, like the
 * Popup element) whose field elements sit anywhere in its rows and columns. The bound form
 * plugin is created and kept in sync from that layout (FormWriter).
 *
 * Shared props of a field element that both sides edit ("core" props). Everything else of a
 * plugin field (conditional logic, calculations, notifications…) is edited in the plugin only.
 */
final class Canvas
{
    public const TYPE = 'bfforms_canvas';
    public const INPUT = 'bfforms_input';
    public const BREAK = 'bfforms_pagebreak';
    /** Plugin field: a plugin field the builder does not model, kept at its place (spec §7.2). */
    public const NATIVE = 'bfforms_native';

    /** Core props edited on both sides; `_bf_snap` holds their values at the last sync. */
    public const CORE = [
        'label', 'field_required', 'field_placeholder', 'field_choices_text',
        // hidden: value · file: extensions, size limit (MB), several files, how many
        'field_default', 'field_accept_text', 'field_maxmb', 'field_multiple', 'field_maxfiles',
    ];
    public const SNAPSHOT = '_bf_snap';

    /** Field kinds a Form field element can have (label => kind), in the order the builder lists them. */
    public const KINDS = [
        'Text' => 'text',
        'Email' => 'email',
        'Phone' => 'tel',
        'Website' => 'url',
        'Paragraph' => 'textarea',
        'Number' => 'number',
        'Drop-down' => 'select',
        'Radio buttons' => 'radio',
        'Checkboxes' => 'checkbox',
        'Consent' => 'consent',
        'Date' => 'date',
        'Name (first and last)' => 'name',
        'File upload' => 'file',
        'Hidden' => 'hidden',
    ];

    public const REF = 'bfforms_form_ref';

    /**
     * Content of a new definition: one section, row and column holding an empty Form canvas, so
     * the builder opens ready to add fields.
     */
    public static function starter(string $title, string $provider = ''): string
    {
        $canvas = ['type' => self::TYPE, 'props' => ['title' => $title] + ($provider !== '' ? ['provider' => $provider] : []), 'children' => []];
        $layout = ['type' => 'layout', 'children' => [['type' => 'section', 'props' => [], 'children' => [
            ['type' => 'row', 'children' => [['type' => 'column', 'props' => [], 'children' => [$canvas]]]],
        ]]]];

        return '<!-- ' . json_encode($layout, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' -->';
    }

    /**
     * Element for one plugin field: a Form field when the builder models its kind (ids, core
     * values and snapshot set, so the next sync sees it as synced), else a Plugin field.
     *
     * @param array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type?: string} $field
     */
    public static function element(array $field): \stdClass
    {
        $node = new \stdClass();
        if ($field['kind'] === '') {
            $node->type = self::NATIVE;
            $node->props = ['field_id' => $field['id'], 'label' => $field['label'], 'field_required' => $field['required'], 'plugin_type' => (string) ($field['type'] ?? '')];
        } else {
            $node->type = self::INPUT;
            $node->props = ['field_kind' => $field['kind'], 'field_id' => $field['id']] + $field['core'] + [self::SNAPSHOT => self::encodeSnapshot($field['core'])];
        }
        self::autoName($node);

        return $node;
    }

    /**
     * Unlinks a Form from its plugin form before the first save into another plugin (spec 0.3.0
     * D1): no form id, and fields with no plugin id or snapshot, so the next sync creates them
     * all there. The builder's values are kept; the old plugin form is left as it is.
     *
     * @param list<array{node: object{props: array<string, mixed>}&\stdClass, page: int}> $fields
     */
    public static function unbind(\stdClass $canvas, array $fields): void
    {
        $props = Value::map($canvas->props ?? []);
        $props['form_id'] = '';
        unset($props['sync_unplaced'], $props['sync_overwritten'], $props['sync_notices']);
        $canvas->props = $props;
        foreach ($fields as ['node' => $node]) {
            if (($node->type ?? '') === self::INPUT) {
                unset($node->props['field_id'], $node->props[self::SNAPSHOT]);
            }
        }
    }

    /** A row with one column holding the given elements. */
    public static function row(\stdClass ...$children): \stdClass
    {
        $column = new \stdClass();
        $column->type = 'column';
        $column->props = [];
        $column->children = $children;
        $row = new \stdClass();
        $row->type = 'row';
        $row->props = [];
        $row->children = [$column];

        return $row;
    }

    /**
     * Content of a definition imported from a plugin form (spec §7.6): one row per field, a page
     * break row between the plugin's pages. Values and snapshots come from the plugin, so the
     * first save writes nothing back.
     *
     * @param list<list<array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type?: string}>> $pages
     */
    public static function imported(string $title, string $provider, string $formId, array $pages, string $formKey): string
    {
        $rows = [];
        foreach ($pages as $i => $fields) {
            if ($i > 0) {
                $break = new \stdClass();
                $break->type = self::BREAK;
                $break->props = [];
                $rows[] = self::row($break);
            }
            foreach ($fields as $field) {
                $rows[] = self::row(self::element($field));
            }
        }
        $canvas = ['type' => self::TYPE, 'props' => ['title' => $title, 'provider' => $provider, 'synced_provider' => $provider, 'form_id' => $formId, 'form_key' => $formKey], 'children' => $rows];
        $layout = ['type' => 'layout', 'children' => [['type' => 'section', 'props' => [], 'children' => [
            ['type' => 'row', 'children' => [['type' => 'column', 'props' => [], 'children' => [$canvas]]]],
        ]]]];

        return '<!-- ' . json_encode($layout, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' -->';
    }

    /**
     * The builder is storing work in progress (builder param `autosave`): labels may be half typed, and
     * the page may be live. The form plugin, the elements and add-ons wait for the next real save.
     *
     * @param array<string, mixed> $params params of a transform
     */
    public static function isAutosave(array $params): bool
    {
        return ($params['autosave'] ?? false) === true;
    }

    /** The first Form canvas of a layout, in document order. */
    public static function find(object $node): ?object
    {
        if (($node->type ?? '') === self::TYPE) {
            return $node;
        }
        foreach ((array) ($node->children ?? []) as $child) {
            if (is_object($child) && ($found = self::find($child)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The settings of the first Form canvas in a stored layout.
     *
     * @return array<string, mixed>
     */
    public static function settings(mixed $layout): array
    {
        $canvas = is_object($layout) ? self::find($layout) : null;

        return Value::map($canvas === null ? [] : ($canvas->props ?? []));
    }

    /**
     * Definition ids placed by the Saved form elements of a layout, in document order.
     *
     * @return list<string>
     */
    public static function references(object $node): array
    {
        $out = [];
        if (($node->type ?? '') === self::REF) {
            $id = Value::text(((array) ($node->props ?? []))['definition'] ?? '');
            if ($id !== '') {
                $out[] = $id;
            }
        }
        foreach ((array) ($node->children ?? []) as $child) {
            if (is_object($child)) {
                array_push($out, ...self::references($child));
            }
        }

        return $out;
    }

    /**
     * Names a field element after its label in the builder tree (the tree shows `node.name`, else
     * the type title). A name the editor typed is never replaced: only an empty one, or the one this
     * method set before (remembered in `_bf_autoname`).
     */
    public static function autoName(\stdClass $node): void
    {
        $props = (array) ($node->props ?? []);
        $label = trim(Value::text($props['label'] ?? ''));
        $name = Value::text($node->name ?? '');
        $auto = Value::text($props['_bf_autoname'] ?? '');
        if ($label === '' || ($name !== '' && $name !== $auto)) {
            return;
        }
        $node->name = $label;
        $props['_bf_autoname'] = $label;
        $node->props = $props;
    }

    /** @var list<array<string, mixed>> canvas props, innermost last, while a canvas renders */
    private static array $stack = [];

    /**
     * Field elements of a canvas in document order, each with its page.
     *
     * A top-level row holding a page break starts the next page; the rest of that row belongs to
     * the new page, several breaks in one row count once, and a break in the first row is ignored. bfforms-steps.js splits the steps
     * by the same rule, so the browser never hides a field the plugin expects on another page.
     *
     * @return list<array{node: object{props: array<string, mixed>}&\stdClass, page: int}>
     */
    public static function fields(object $canvas): array
    {
        $out = [];
        $page = 1;
        $walk = static function (object $node) use (&$walk, &$out, &$page): void {
            foreach ((array) ($node->children ?? []) as $child) {
                if (!$child instanceof \stdClass) {
                    continue;
                }
                $type = $child->type ?? '';
                if ($type === self::INPUT || $type === self::NATIVE) {
                    self::readProps($child);
                    $out[] = ['node' => $child, 'page' => $page];
                } elseif ($type !== self::TYPE && $type !== self::BREAK) {
                    $walk($child);
                }
            }
        };
        $first = true;
        foreach ((array) ($canvas->children ?? []) as $row) {
            if (!$row instanceof \stdClass) {
                continue;
            }
            // A break in the first row has no page before it.
            if (!$first && self::hasBreak($row)) {
                ++$page;
            }
            $first = false;
            $walk((object) ['children' => [$row]]);
        }

        return $out;
    }

    /**
     * A stored layout decodes settings as an object, YOOtheme hands them over as an array: always an array here.
     *
     * @phpstan-assert object{props: array<string, mixed>}&\stdClass $node
     */
    private static function readProps(\stdClass $node): void
    {
        $node->props = Value::map($node->props ?? []);
    }

    /** Whether a node is or holds a page break (a nested Form's breaks are its own). */
    private static function hasBreak(\stdClass $node): bool
    {
        $type = $node->type ?? '';
        if ($type === self::BREAK) {
            return true;
        }
        if ($type === self::TYPE) {
            return false;
        }
        foreach ((array) ($node->children ?? []) as $child) {
            if ($child instanceof \stdClass && self::hasBreak($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The nearest canvas among a transform's ancestors (`path`, nearest first).
     *
     * @param iterable<mixed> $path
     */
    public static function ancestor(iterable $path): ?object
    {
        foreach ($path as $node) {
            if (is_object($node) && ($node->type ?? '') === self::TYPE) {
                return $node;
            }
        }

        return null;
    }

    /**
     * Three-way merge of core props. A prop the builder changed since the last sync (value ≠
     * snapshot) wins; any other prop takes the plugin's current value.
     *
     * @param array<string, mixed> $props   element props
     * @param array<string, mixed> $remote  plugin's current core values
     * @return array{values: array<string, mixed>, changed: list<string>, conflicts: array<string, array{plugin: mixed, builder: mixed}>}
     *         merged values, keys the builder changed, and keys both sides changed (the builder won)
     */
    public static function merge(array $props, array $remote): array
    {
        $snap = self::snapshot($props);
        $values = [];
        $changed = [];
        $conflicts = [];
        foreach (self::CORE as $key) {
            $local = $props[$key] ?? null;
            if ($snap === null || !array_key_exists($key, $snap) || self::norm($local) !== self::norm($snap[$key])) {
                // No snapshot yet (a new field) or edited in the builder.
                $values[$key] = $local;
                $changed[] = $key;
                if ($snap !== null && array_key_exists($key, $snap) && array_key_exists($key, $remote)
                    && self::norm($remote[$key]) !== self::norm($snap[$key]) && self::norm($remote[$key]) !== self::norm($local)) {
                    $conflicts[$key] = ['plugin' => $remote[$key], 'builder' => $local];
                }
            } else {
                $values[$key] = $remote[$key] ?? $local;
            }
        }

        return ['values' => $values, 'changed' => $changed, 'conflicts' => $conflicts];
    }

    /**
     * @param array<string, mixed> $props
     * @return array<string, mixed>|null
     */
    public static function snapshot(array $props): ?array
    {
        $raw = $props[self::SNAPSHOT] ?? null;
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $snap = json_decode($raw, true);

        return is_array($snap) ? Value::map($snap) : null;
    }

    /** @param array<string, mixed> $values */
    public static function encodeSnapshot(array $values): string
    {
        return (string) json_encode(array_intersect_key($values, array_flip(self::CORE)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function norm(mixed $v): string
    {
        if (is_bool($v)) {
            return $v ? '1' : '';
        }

        return trim(str_replace("\r\n", "\n", (string) (is_scalar($v) ? $v : '')));
    }

    /** @param array<string, mixed> $props */
    public static function push(array $props): void
    {
        self::$stack[] = $props;
    }

    public static function pop(): void
    {
        array_pop(self::$stack);
    }

    /** @return array<string, mixed>|null props of the canvas being rendered */
    public static function current(): ?array
    {
        return self::$stack === [] ? null : self::$stack[count(self::$stack) - 1];
    }
}
