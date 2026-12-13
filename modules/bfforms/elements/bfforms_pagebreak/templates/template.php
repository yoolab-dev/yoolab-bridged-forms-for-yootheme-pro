<?php

defined('ABSPATH') || defined('_JEXEC') || exit();

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var \YOOtheme\View $this
 */

$isCustomizer = (bool) \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer');
$title = (string) ($props['title'] ?? '');

echo '<div' . $this->attrs($attrs + ['data-bfforms-break' => true]) . '>';
if ($isCustomizer) {
    echo '<hr class="uk-divider-icon uk-margin-remove-bottom"><div class="uk-text-meta uk-text-center">Page break' . ($title !== '' ? ' — ' . $this->e($title) : '') . '</div>';
}
echo '</div>';
