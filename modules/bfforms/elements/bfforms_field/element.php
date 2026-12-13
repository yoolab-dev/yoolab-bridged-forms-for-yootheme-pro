<?php

declare(strict_types=1);

namespace Bfforms;

defined('ABSPATH') || defined('_JEXEC') || exit();

/*
 * One field of the bound form. Binding props (field_*) are written by "Sync fields" and are
 * read-only here; only layout props are editable, so the plugin stays the source of truth.
 */
return [
    'name' => 'bfforms_field',
    'title' => 'Field',
    'width' => 500,
    'defaults' => [
        'width' => '1-1',
        'width_breakpoint' => 's',
    ],
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
    ],
    'fields' => [
        'label' => [
            'label' => 'Label',
            'description' => 'Overrides the label from the form plugin. Leave the synced value to keep them in step.',
        ],
        'help' => [
            'label' => 'Help text',
            'type' => 'textarea',
            'attrs' => ['rows' => 2],
        ],
        'field_info' => [
            'label' => 'Bound to',
            'description' => 'Plugin field id and type, set by "Sync fields". Change the field in the form plugin, not here.',
            'type' => 'bfforms-binding',
        ],
        'width' => [
            'label' => 'Width',
            'type' => 'select',
            'options' => [
                'Full' => '1-1',
                'Half' => '1-2',
                'Third' => '1-3',
                'Two thirds' => '2-3',
                'Quarter' => '1-4',
                'Three quarters' => '3-4',
                'Auto' => 'auto',
                'Expand' => 'expand',
            ],
        ],
        'width_breakpoint' => [
            'label' => 'Width breakpoint',
            'description' => 'Below this breakpoint the field takes the full width.',
            'type' => 'select',
            'options' => [
                'Always' => '',
                'Small (Phone Landscape)' => 's',
                'Medium (Tablet Landscape)' => 'm',
                'Large (Desktop)' => 'l',
            ],
        ],
        'status' => '${builder.statusItem}',
        'id' => '${builder.id}',
        'class' => '${builder.cls}',
        'attributes' => '${builder.attrs}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                [
                    'title' => 'Content',
                    'fields' => ['label', 'help', 'field_info'],
                ],
                [
                    'title' => 'Settings',
                    'fields' => ['width', 'width_breakpoint'],
                ],
                '${builder.advancedItem}',
            ],
        ],
    ],
];
