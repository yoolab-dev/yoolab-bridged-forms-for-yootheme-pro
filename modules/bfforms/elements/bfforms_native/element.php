<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Builder\Canvas;

defined('ABSPATH') || defined('_JEXEC') || exit();

/*
 * Plugin field inside a Form: a plugin field of a type the builder does not design (GF list,
 * address, product…). It holds the field's place, so its page and order follow the layout; the
 * field itself is edited in the plugin. Created by import or "add the fields that exist only in
 * the form plugin", not from the picker (it needs an existing field id).
 */
return [
    'name' => Canvas::NATIVE,
    'title' => 'Plugin field',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    // Not in the element picker (an empty one has no field to hold); like YOOtheme's own item
    // elements it still renders, edits and moves in the builder.
    'width' => 400,
    'defaults' => ['field_id' => '', 'label' => '', 'field_required' => false, 'plugin_type' => ''],
    'templates' => ['render' => __DIR__ . '/templates/template.php'],
    'fields' => [
        'field_id' => [
            'label' => 'Plugin field',
            'description' => 'Field id (Gravity Forms) or tag name (Contact Form 7) in the plugin form. Edit this field, its label and its options in the plugin.',
            'attrs' => ['readonly' => true],
        ],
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
                ['title' => 'Content', 'fields' => ['field_id']],
                '${builder.advanced}',
            ],
        ],
    ],
];
