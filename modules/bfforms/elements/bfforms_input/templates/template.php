<?php

/**
 * Form field (PoC): maps the element's props onto the bridged field template, so builder-first
 * fields render exactly like synced ones (same names f[<id>], error containers, UIkit classes).
 *
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var \YOOtheme\View $this
 */

use Bfforms\Builder\Canvas;

$canvas = Canvas::current();
$isCustomizer = (bool) \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer');

if ($canvas === null || ($props['field_id'] ?? '') === '') {
    if ($isCustomizer) {
        $why = $canvas === null ? 'Place this field inside a Form element.' : 'Save to create this field in Gravity Forms.';
        echo '<div' . $this->attrs($attrs) . '><div class="uk-placeholder uk-padding-small uk-margin-remove">'
            . $this->e((string) ($props['label'] ?? '')) . ' — ' . $this->e($why) . '</div></div>';
    }

    return;
}

$kind = (string) ($props['field_kind'] ?? 'text');
$choices = [];
foreach (preg_split('/\R/', (string) ($props['field_choices_text'] ?? '')) ?: [] as $line) {
    if (trim($line) === '') {
        continue;
    }
    [$text, $value] = array_pad(array_map('trim', explode('|', $line, 2)), 2, null);
    $choices[] = ['label' => $text, 'value' => $value ?? $text, 'selected' => false];
}

$element = $canvas;
$fieldProps = [
    'field_id' => (string) $props['field_id'],
    'field_type' => $kind,
    'field_label' => (string) ($props['label'] ?? ''),
    'label' => (string) ($props['label'] ?? ''),
    'field_required' => !empty($props['field_required']),
    'field_multiple' => $kind === 'checkbox',
    'field_choices' => $choices,
    'field_placeholder' => (string) ($props['field_placeholder'] ?? ''),
    'field_default' => '',
    'field_accept' => [],
    'field_maxbytes' => null,
    'field_maxfiles' => null,
    'field_maxlength' => null,
    'field_minlength' => null,
    'field_min' => null,
    'field_max' => null,
    'help' => (string) ($props['help'] ?? ''),
    'width' => '1-1',
    'width_breakpoint' => '',
];

echo '<div' . $this->attrs($attrs) . '>';
(function (array $props, array $element): void {
    include __DIR__ . '/../../bfforms_field/templates/template.php';
})->call($this, $fieldProps, $element);
echo '</div>';
