<?php

declare(strict_types=1);

namespace Bfforms;

/**
 * Reads values of unknown type where they enter (form plugins' stored arrays, builder settings, database
 * rows): the expected type or an empty value, never a warning and never the word "Array" in a form.
 */
final class Value
{
    public static function text(mixed $value, string $default = ''): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : $default;
    }

    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * An array or a decoded JSON object, by key.
     *
     * @return array<string, mixed>
     */
    public static function map(mixed $value): array
    {
        $out = [];
        foreach (is_object($value) ? get_object_vars($value) : (is_array($value) ? $value : []) as $key => $item) {
            $out[(string) $key] = $item;
        }

        return $out;
    }

    /**
     * The arrays (or decoded objects) in a list, everything else left out. Keys are kept.
     *
     * @return array<int|string, array<string, mixed>>
     */
    public static function maps(mixed $value): array
    {
        return array_map(self::map(...), array_filter(is_object($value) ? get_object_vars($value) : (is_array($value) ? $value : []), static fn(mixed $item): bool => is_array($item) || is_object($item)));
    }
}
