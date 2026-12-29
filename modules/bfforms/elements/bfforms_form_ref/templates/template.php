<?php

defined('ABSPATH') || defined('_JEXEC') || exit();

// The element itself is in content.php, with the same variables: a fault there costs the form, not the page.
$variables = get_defined_vars();
echo \Bfforms\Builder\Contained::html('render.form_ref', function () use ($variables): void {
    extract($variables, EXTR_SKIP);
    require __DIR__ . '/content.php';
});
