<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Builder\Canvas;
use Bfforms\Builder\Contained;
use Bfforms\Builder\FormWriters;

defined('ABSPATH') || defined('_JEXEC') || exit();

/*
 * Page break (PoC) inside a Form: fields after it go on the next page (a Gravity Forms page; a
 * browser step only for Contact Form 7), and the
 * visitor sees one step at a time (bfforms-steps.js). Put it in its own row: a step is the run
 * of the Form's rows between two breaks.
 */
// Not in the element picker when no active form plugin can store pages (WPForms Lite). element.php
// also loads on visitor requests, which have no picker.
$offered = !\YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer') || Contained::run('element.pagebreak', static fn(): bool => \YOOtheme\app(FormWriters::class)->pages(), true);

return [
    'name' => Canvas::BREAK,
    'title' => 'Page break',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => $offered,
    'width' => 300,
    'defaults' => ['title' => ''],
    'templates' => ['render' => __DIR__ . '/templates/template.php'],
    'fields' => [
        'title' => ['label' => 'Step title', 'description' => 'Optional, shown in the builder only for now.'],
        'name' => '${builder.name}',
        'status' => '${builder.status}',
        'id' => '${builder.id}',
        'class' => '${builder.cls}',
        'attributes' => '${builder.attrs}',
        'css' => ['label' => 'CSS', 'type' => 'editor', 'editor' => 'code', 'mode' => 'css'],
        'transform' => '${builder.transform}',
        'source' => '${builder.source}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                ['title' => 'Content', 'fields' => ['title']],
                '${builder.advanced}',
            ],
        ],
    ],
];
