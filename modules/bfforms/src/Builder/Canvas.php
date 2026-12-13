<?php

declare(strict_types=1);

namespace Bfforms\Builder;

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

    /** Core props edited on both sides; `_bf_snap` holds their values at the last sync. */
    public const CORE = ['label', 'field_required', 'field_placeholder', 'field_choices_text'];
    public const SNAPSHOT = '_bf_snap';

    public const REF = 'bfforms_form_ref';

    /**
     * Content of a new definition: one section, row and column holding an empty Form canvas, so
     * the builder opens ready to add fields.
     */
    public static function starter(string $title): string
    {
        $canvas = ['type' => self::TYPE, 'props' => ['title' => $title], 'children' => []];
        $layout = ['type' => 'layout', 'children' => [['type' => 'section', 'props' => [], 'children' => [
            ['type' => 'row', 'children' => [['type' => 'column', 'props' => [], 'children' => [$canvas]]]],
        ]]]];

        return '<!-- ' . json_encode($layout, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' -->';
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

    /** @var list<array<string, mixed>> canvas props, innermost last, while a canvas renders */
    private static array $stack = [];

    /**
     * Field elements of a canvas in document order, each with its page (1 + page breaks before it).
     *
     * @return list<array{node: \stdClass, page: int}>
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
                if ($type === self::BREAK) {
                    ++$page;
                } elseif ($type === self::INPUT) {
                    $out[] = ['node' => $child, 'page' => $page];
                } elseif ($type !== self::TYPE) {
                    $walk($child);
                }
            }
        };
        $walk($canvas);

        return $out;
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
     * @return array{values: array<string, mixed>, changed: list<string>} merged values and the keys the builder changed
     */
    public static function merge(array $props, array $remote): array
    {
        $snap = self::snapshot($props);
        $values = [];
        $changed = [];
        foreach (self::CORE as $key) {
            $local = $props[$key] ?? null;
            if ($snap === null || !array_key_exists($key, $snap) || self::norm($local) !== self::norm($snap[$key])) {
                // No snapshot yet (a new field) or edited in the builder.
                $values[$key] = $local;
                $changed[] = $key;
            } else {
                $values[$key] = $remote[$key] ?? $local;
            }
        }

        return ['values' => $values, 'changed' => $changed];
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

        return is_array($snap) ? $snap : null;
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
