<?php

defined('ABSPATH') || defined('_JEXEC') || exit();

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var \YOOtheme\View $this
 */

$isCustomizer = (bool) \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer');
$label = (string) ($props['label'] ?? '');
$type = (string) ($props['plugin_type'] ?? '');
$canvas = \Bfforms\Builder\Canvas::current();
$plugin = ($canvas !== null ? \YOOtheme\app(\Bfforms\Builder\FormWriters::class)->current($canvas)->label() : '') ?: 'form plugin';

echo '<div' . $this->attrs($attrs + ['data-bfforms-native' => (string) ($props['field_id'] ?? '')]) . '>';
if ($type === 'section' && $label !== '') {
    // A GF section break reads as a heading; its field holds no value.
    echo '<h3 class="uk-h4">' . $this->e($label) . '</h3>';
}
if ($isCustomizer) {
    if (!empty($props['sync_missing'])) {
        echo '<div class="uk-alert uk-alert-danger">' . $this->e($plugin) . ' field ' . $this->e((string) ($props['field_id'] ?? '')) . ' no longer exists: delete this element.</div>';
    } elseif ($type !== 'section') {
        echo '<div class="uk-placeholder uk-padding-small uk-margin-remove">'
            . $this->e($label !== '' ? $label : 'Plugin field') . (!empty($props['field_required']) ? ' <span class="uk-text-danger">(required)</span>' : '')
            . ' <span class="uk-text-meta">— ' . $this->e($plugin . ' ' . ($type !== '' ? $type : 'field')) . ' field, edited in ' . $this->e($plugin) . '. '
            . (!empty($props['field_required']) ? 'Not shown on this form yet: as a required field it blocks every submission.' : 'Not shown on this form yet.') . '</span></div>';
    }
}
echo '</div>';
