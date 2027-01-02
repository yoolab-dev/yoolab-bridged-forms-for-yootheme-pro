<?php

defined('ABSPATH') || defined('_JEXEC') || exit();

/**
 * Form field (PoC): maps the element's props onto the bridged field template, so builder-first
 * fields render exactly like synced ones (same names f[<id>], error containers, UIkit classes).
 *
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var \YOOtheme\View $this
 */

use Bfforms\Builder\Canvas;
use Bfforms\I18n;

$canvas = Canvas::current();
$isCustomizer = (bool) \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer');

if ($canvas === null || ($props['field_id'] ?? '') === '') {
    if ($isCustomizer) {
        $why = $canvas === null ? I18n::admin('Place this field inside a Form element.') : I18n::admin('Save to create this field in the form plugin.');
        echo '<div' . $this->attrs($attrs) . '><div class="uk-placeholder uk-padding-small uk-margin-remove">'
            . $this->e((string) ($props['label'] ?? '')) . ' — ' . $this->e($why) . '</div></div>';
    }

    return;
}

$kind = (string) ($props['field_kind'] ?? 'text');
$writer = \YOOtheme\app(\Bfforms\Builder\FormWriters::class)->current($canvas);
$choiceText = $writer->postsChoiceText();
$choices = [];
foreach (preg_split('/\R/', (string) ($props['field_choices_text'] ?? '')) ?: [] as $line) {
    if (trim($line) === '') {
        continue;
    }
    [$text, $value] = array_pad(array_map('trim', explode('|', $line, 2)), 2, null);
    $choices[] = ['label' => $text, 'value' => $choiceText ? $text : ($value ?? $text), 'selected' => false];
}

// The field template prefixes DOM ids with the form key: distinct per Form, so two Forms on one
// page never share an id (or a label's for=).
$element = $canvas + ['form' => ['key' => (string) ($canvas['form_key'] ?? '')]];
$accept = array_values(array_unique(array_map(
    static fn(string $e): string => '.' . ltrim(strtolower(trim($e)), '.'),
    array_filter(explode(',', (string) ($props['field_accept_text'] ?? '')), static fn(string $e): bool => trim($e) !== ''),
)));
$multipleFiles = $kind === 'file' && !empty($props['field_multiple']);
$fieldProps = [
    'field_id' => $writer->inputName((string) ($canvas['form_id'] ?? ''), (string) $props['field_id']),
    'field_type' => $kind,
    'field_label' => (string) ($props['label'] ?? ''),
    'label' => (string) ($props['label'] ?? ''),
    'field_required' => !empty($props['field_required']),
    'field_multiple' => $kind === 'checkbox' || $multipleFiles,
    'field_choices' => $choices,
    'field_placeholder' => (string) ($props['field_placeholder'] ?? ''),
    'field_default' => $kind === 'hidden' ? (string) ($props['field_default'] ?? '') : '',
    'field_accept' => $kind === 'file' ? $accept : [],
    'field_maxbytes' => $kind === 'file' && is_numeric($props['field_maxmb'] ?? null) && (float) $props['field_maxmb'] > 0 ? (int) ((float) $props['field_maxmb'] * 1024 * 1024) : null,
    'field_maxfiles' => $multipleFiles && is_numeric($props['field_maxfiles'] ?? null) && (int) $props['field_maxfiles'] > 0 ? (int) $props['field_maxfiles'] : null,
    'field_maxlength' => null,
    'field_minlength' => null,
    'field_min' => null,
    'field_max' => null,
    'help' => (string) ($props['help'] ?? ''),
    'width' => '1-1',
    'width_breakpoint' => '',
];

// A name field: first and last inputs side by side, named as the form plugin expects.
$nameInputs = $writer->nameInputs((string) $props['field_id']);
$parts = $kind === 'name'
    ? [
        ['field_id' => $nameInputs[0], 'field_type' => 'text', 'label' => $fieldProps['label'] . ' — ' . I18n::t('First'), 'field_label' => I18n::t('First'), 'width' => '1-2'],
        ['field_id' => $nameInputs[1], 'field_type' => 'text', 'label' => $fieldProps['label'] . ' — ' . I18n::t('Last'), 'field_label' => I18n::t('Last'), 'width' => '1-2'],
    ]
    : [[]];

// Show/hide rule from the plugin, evaluated in the browser (bfforms-logic.js).
$logic = $writer->logic((string) ($canvas['form_id'] ?? ''), (string) $props['field_id']);
if ($logic !== null && !$isCustomizer) {
    $attrs['data-bfforms-logic'] = json_encode($logic, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

echo '<div' . $this->attrs($attrs) . '>';
if ($kind === 'name') {
    echo '<div class="uk-grid-small" uk-grid>';
}
foreach ($parts as $part) {
    (function (array $props, array $element): void {
        include __DIR__ . '/../../bfforms_field/templates/template.php';
    })->call($this, $part + $fieldProps, $element);
}
if ($kind === 'name') {
    echo '</div>';
}
echo '</div>';
