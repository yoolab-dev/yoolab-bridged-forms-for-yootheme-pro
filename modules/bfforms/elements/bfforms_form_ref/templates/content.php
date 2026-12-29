<?php

defined('ABSPATH') || defined('_JEXEC') || exit();

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var list<object> $children  the definition's Form canvas, injected at preload
 * @var \YOOtheme\Builder $builder
 * @var \YOOtheme\View $this
 */

use Bfforms\Builder\DefinitionStore;

$isCustomizer = (bool) \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer');
$id = (string) ($props['definition'] ?? '');

if ($children === [] && !$isCustomizer) {
    return;
}

$el = $this->el('div');
echo $el($props, $attrs);

if ($isCustomizer) {
    $edit = $id !== '' ? \YOOtheme\app(DefinitionStore::class)->editUrl($id) : null;
    $message = match (true) {
        $id === '' => 'Pick a form in this element\'s settings, or create one in ' . \YOOtheme\app(DefinitionStore::class)->place() . '.',
        !empty($props['missing']) => "Form #{$id} no longer exists.",
        default => '',
    };
    if ($message !== '') {
        echo '<div class="uk-placeholder uk-margin-remove">' . $this->e($message) . '</div>';
    }
    if ($edit !== null) {
        // The definition is shared: it opens in its own builder; this page comes back after.
        echo '<div class="uk-margin-small-bottom uk-text-right"><a class="uk-button uk-button-default uk-button-small" target="_top" href="'
            . $this->e($edit) . '">Edit form</a></div>';
    }
}

echo $builder->render($children);
echo $el->end();
