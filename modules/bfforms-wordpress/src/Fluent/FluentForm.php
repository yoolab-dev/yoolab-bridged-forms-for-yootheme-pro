<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Fluent;

use Bfforms\Value;

/**
 * Reads a form as Fluent Forms stores it: a list of elements, where a container holds columns with elements of its own.
 * Shared by the adapter (submissions) and the writer (builder).
 */
final class FluentForm
{
    /** The inputs of a Name field the bridge shows, in order. */
    public const NAME_PARTS = ['first_name', 'middle_name', 'last_name'];

    /** Elements with a tick box that means "yes": what they post when ticked is always the same. */
    public const CONSENT = ['gdpr_agreement', 'terms_and_condition'];

    /**
     * Every element but the containers, in form order.
     *
     * @param array<mixed> $elements
     * @return list<array<string, mixed>>
     */
    public static function flat(array $elements): array
    {
        $out = [];
        foreach (Value::maps($elements) as $element) {
            if (self::element($element) !== 'container') {
                $out[] = $element;
                continue;
            }
            foreach (Value::maps($element['columns'] ?? []) as $column) {
                array_push($out, ...self::flat(Value::maps($column['fields'] ?? [])));
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $field */
    public static function element(array $field): string
    {
        return Value::text($field['element'] ?? '');
    }

    /** @param array<string, mixed> $field */
    public static function name(array $field): string
    {
        return self::attribute($field, 'name');
    }

    /** @param array<string, mixed> $field */
    public static function attribute(array $field, string $key): string
    {
        return Value::text(Value::map($field['attributes'] ?? [])[$key] ?? '');
    }

    /**
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    public static function settings(array $field): array
    {
        return Value::map($field['settings'] ?? []);
    }

    /** @param array<string, mixed> $field */
    public static function setting(array $field, string $key): string
    {
        return Value::text(self::settings($field)[$key] ?? '');
    }

    /** @param array<string, mixed> $field */
    public static function rule(array $field, string $rule): mixed
    {
        return Value::map(Value::map(self::settings($field)['validation_rules'] ?? [])[$rule] ?? [])['value'] ?? null;
    }

    /** @param array<string, mixed> $field */
    public static function required(array $field): bool
    {
        return self::yes(self::rule($field, 'required'));
    }

    /** Stored by its editor as a boolean, by an import as text. */
    public static function yes(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'yes'], true);
    }

    /**
     * The inputs a Name field shows, by part.
     *
     * @param array<string, mixed> $field
     * @return array<string, array<string, mixed>>
     */
    public static function nameParts(array $field): array
    {
        $parts = Value::maps($field['fields'] ?? []);
        $out = [];
        foreach (self::NAME_PARTS as $part) {
            if (isset($parts[$part]) && self::yes(self::settings($parts[$part])['visible'] ?? false)) {
                $out[$part] = Value::map($parts[$part]);
            }
        }

        return $out;
    }

    /**
     * The choices of a drop-down, radio buttons or checkboxes.
     *
     * @param array<string, mixed> $field
     * @return list<array<string, mixed>>
     */
    public static function choices(array $field): array
    {
        return array_values(Value::maps(self::settings($field)['advanced_options'] ?? []));
    }

    /** @param array<string, mixed> $field */
    public static function multiple(array $field): bool
    {
        return self::element($field) === 'input_checkbox' || self::yes(Value::map($field['attributes'] ?? [])['multiple'] ?? false);
    }

    /** @param array<string, mixed> $field choices in groups, each with a list of its own */
    public static function grouped(array $field): bool
    {
        return array_filter(self::choices($field), static fn(array $c): bool => is_array($c['options'] ?? null)) !== [];
    }

    /** @param array<string, mixed> $field a choice where the visitor writes the answer */
    public static function hasOther(array $field): bool
    {
        return self::yes(self::settings($field)['enable_other_option'] ?? false);
    }

    /** @param array<string, mixed> $field PHP format of a date field, as Fluent Forms falls back to it */
    public static function dateFormat(array $field): string
    {
        return self::setting($field, 'date_format') ?: 'm/d/Y';
    }

    /** @param array<string, mixed> $field the format asks for a time of day */
    public static function hasTime(array $field): bool
    {
        return preg_match('/[HhGgis]/', self::dateFormat($field)) === 1;
    }

    /** @param array<string, mixed> $field a number shown with separators, or worked out from other fields: its script does both */
    public static function scriptedNumber(array $field): bool
    {
        return self::setting($field, 'numeric_formatter') !== ''
            || self::yes(Value::map(self::settings($field)['calculation_settings'] ?? [])['status'] ?? false);
    }

    /** A value that Fluent Forms fills in when it shows the form (`{user.user_email}`). */
    public static function isCode(string $value): bool
    {
        return preg_match('/\{[^{}]+\}/', $value) === 1;
    }

    /** Labels and messages are HTML in Fluent Forms: the bridge shows text. */
    public static function text(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** The HTML that text() reads as this text: the text itself, unless HTML would read something else in it ("under <18"). */
    public static function html(string $text): string
    {
        return self::text($text) === $text ? $text : htmlspecialchars($text, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Whether this Fluent Forms is new enough to be used. */
    public static function usable(?string $version): bool
    {
        return $version !== null && version_compare($version, FluentSource::MIN_VERSION, '>=');
    }
}
