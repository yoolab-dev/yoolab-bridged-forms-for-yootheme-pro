<?php

declare(strict_types=1);

namespace Bfforms\Embed;

/**
 * Adds the theme's own UIkit classes to a form plugin's markup, so embed mode looks like the
 * rest of the YOOtheme site without copying any colour or size into our CSS (the compiled
 * theme exposes no CSS variables for them). Only classes change: no element, attribute or
 * text is removed, so the plugin's own script keeps working.
 *
 * Any parse problem returns the markup untouched.
 */
final class EmbedStyler
{
    private const TEXT_TYPES = ['text', 'email', 'url', 'tel', 'number', 'date', 'datetime-local', 'time', 'month', 'week', 'password', 'search'];

    /**
     * @param array{size?: string, style?: string, button?: string} $options UIkit modifiers from the element
     * @param array<string, string> $plain EmbedHints::$plain
     */
    public static function style(string $html, array $options = [], array $plain = []): string
    {
        if (trim($html) === '' || !class_exists(\DOMDocument::class)) {
            return $html;
        }

        $size = self::modifier($options['size'] ?? '', 'uk-form-');
        $style = self::modifier($options['style'] ?? '', 'uk-form-');
        $button = 'uk-button ' . (self::modifier($options['button'] ?? 'primary', 'uk-button-') ?: 'uk-button-primary');

        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // The XML declaration makes libxml read the fragment as UTF-8.
        $loaded = $doc->loadHTML('<?xml encoding="UTF-8"><div id="bfforms-embed-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $loaded ? $doc->getElementById('bfforms-embed-root') : null;
        if ($root === null) {
            return $html;
        }

        foreach ($root->getElementsByTagName('*') as $el) {
            $tag = strtolower($el->tagName);
            // Defaults from HTML: <input> is text, <button> submits.
            $type = strtolower($el->getAttribute('type')) ?: match ($tag) {
                'input' => 'text', 'button' => 'submit', default => '',
            };
            $classes = match (true) {
                $tag === 'textarea' => "uk-textarea {$size} {$style}",
                $tag === 'select' => "uk-select {$size} {$style}",
                $tag === 'input' && in_array($type, self::TEXT_TYPES, true) => "uk-input {$size} {$style}",
                $tag === 'input' && $type === 'checkbox' => 'uk-checkbox',
                $tag === 'input' && $type === 'radio' => 'uk-radio',
                ($tag === 'input' || $tag === 'button') && $type === 'submit' => $button,
                $tag === 'label' && self::wrapsTextControl($el) => 'uk-form-label',
                default => '',
            };
            if (trim($classes) !== '') {
                self::addClasses($el, $classes, $plain);
            }
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    private static function wrapsTextControl(\DOMElement $label): bool
    {
        foreach (['textarea', 'select', 'input'] as $tag) {
            foreach ($label->getElementsByTagName($tag) as $control) {
                if ($tag !== 'input' || in_array(strtolower($control->getAttribute('type') ?: 'text'), self::TEXT_TYPES, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param array<string, string> $plain */
    private static function addClasses(\DOMElement $el, string $classes, array $plain): void
    {
        $current = array_map(static fn(string $class): string => $plain[$class] ?? $class, preg_split('/\s+/', trim($el->getAttribute('class'))) ?: []);
        $add = preg_split('/\s+/', trim($classes)) ?: [];
        $el->setAttribute('class', implode(' ', array_values(array_unique(array_filter([...$current, ...$add])))));
    }

    /** Only known-safe modifier names reach the class attribute. */
    private static function modifier(string $value, string $prefix): string
    {
        return preg_match('/^[a-z]{1,16}$/', $value) === 1 ? $prefix . $value : '';
    }
}
