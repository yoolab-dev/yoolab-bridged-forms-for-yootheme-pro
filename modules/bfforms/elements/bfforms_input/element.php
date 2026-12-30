<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Builder\Canvas;
use Bfforms\Builder\Contained;
use Bfforms\Builder\FormWriters;

defined('ABSPATH') || defined('_JEXEC') || exit();

/*
 * Form field (PoC) placed anywhere inside a Form (bfforms_canvas). Its core props (label,
 * required, placeholder, choices) are kept in sync with the plugin field both ways:
 * - load: values changed in GF since the last sync replace the element's, unless the builder
 *   changed that prop too (Canvas::merge; the builder wins);
 * - save: the Form's save transform writes the builder's changes into GF (GfFormWriter).
 */
$kinds = Canvas::KINDS;
// Only kinds an active form plugin can store (WPForms Lite has no date, Convert Forms no name…).
// element.php also loads on visitor requests, which never read the settings.
if (\YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer')) {
    $kinds = array_intersect($kinds, Contained::run('element.input', static fn(): array => \YOOtheme\app(FormWriters::class)->kinds(), $kinds));
}

return [
    'name' => Canvas::INPUT,
    'title' => 'Form field',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'width' => 500,
    'defaults' => [
        'field_kind' => 'text',
        'label' => 'Field',
        'field_required' => false,
        'field_placeholder' => '',
        'field_choices_text' => '',
        'field_default' => '',
        'field_accept_text' => '',
        'field_maxmb' => '',
        'field_multiple' => false,
        'field_maxfiles' => '',
        'help' => '',
        'field_id' => '',
    ],
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
    ],
    'transforms' => [
        'load' => function ($node, $params) {
            // On save the builder's values are the input of the sync; never overwrite them here.
            if (($params['context'] ?? null) === 'save') {
                if (!Canvas::isAutosave($params)) {
                    Canvas::autoName($node);
                }

                return;
            }
            $canvas = Canvas::ancestor($params['path'] ?? []);
            $formId = (string) ($canvas->props['form_id'] ?? '');
            $fieldId = (string) ($node->props['field_id'] ?? '');
            // Without the form plugin's answer the field keeps what the last save stored.
            $remote = $canvas !== null
                ? Contained::run('load.input', static fn(): ?array => \YOOtheme\app(FormWriters::class)->current((array) $canvas->props)->read($formId, $fieldId, (string) ($node->props['field_kind'] ?? '')))
                : null;
            if ($remote === null) {
                Canvas::autoName($node);

                return;
            }
            $merged = Canvas::merge($node->props, $remote);
            foreach ($merged['values'] as $key => $value) {
                $node->props[$key] = $value;
            }
            // Props the builder did not change now match GF; keep the builder's pending edits.
            if ($merged['changed'] === []) {
                $node->props[Canvas::SNAPSHOT] = Canvas::encodeSnapshot($remote);
            }
            Canvas::autoName($node);
        },
    ],
    'fields' => [
        'field_kind' => [
            'label' => 'Type',
            'type' => 'select',
            'options' => $kinds,
        ],
        'label' => ['label' => 'Label'],
        'field_required' => ['type' => 'checkbox', 'text' => 'Required'],
        'field_placeholder' => [
            'label' => 'Placeholder',
            'show' => "field_kind != 'radio' && field_kind != 'checkbox' && field_kind != 'consent' && field_kind != 'name' && field_kind != 'file' && field_kind != 'hidden'",
        ],
        'field_choices_text' => [
            'label' => 'Choices',
            'description' => 'One per line. Use "Label|value" for a value different from the label.',
            'type' => 'textarea',
            'attrs' => ['rows' => 5],
            'show' => "field_kind == 'select' || field_kind == 'radio' || field_kind == 'checkbox'",
        ],
        'field_default' => [
            'label' => 'Value',
            'description' => 'Sent with every submission; visitors do not see it.',
            'show' => "field_kind == 'hidden'",
        ],
        'field_accept_text' => [
            'label' => 'Allowed file types',
            'description' => 'Extensions separated by commas, e.g. "pdf, jpg, png". Empty: what the form plugin allows.',
            'show' => "field_kind == 'file'",
        ],
        'field_maxmb' => [
            'label' => 'Maximum size per file (MB)',
            'description' => 'Empty: the site\'s upload limit.',
            'type' => 'number',
            'show' => "field_kind == 'file'",
        ],
        'field_multiple' => [
            'type' => 'checkbox',
            'text' => 'Allow several files',
            'show' => "field_kind == 'file'",
        ],
        'field_maxfiles' => [
            'label' => 'Maximum number of files',
            'type' => 'number',
            'show' => "field_kind == 'file' && field_multiple",
        ],
        'help' => ['label' => 'Help text', 'show' => "field_kind != 'hidden'"],
        'field_id' => [
            'label' => 'Plugin field',
            'description' => 'Id of the field in the form plugin, set on save. Conditional logic, validation rules and everything else: edit this field in the plugin.',
            'attrs' => ['readonly' => true],
        ],
        'margin_top' => '${builder.margin_top}',
        'margin_bottom' => '${builder.margin_bottom}',
        'visibility' => '${builder.visibility}',
        'name' => '${builder.name}',
        'status' => '${builder.status}',
        'id' => '${builder.id}',
        'class' => '${builder.cls}',
        'attributes' => '${builder.attrs}',
        'css' => ['label' => 'CSS', 'type' => 'editor', 'editor' => 'code', 'mode' => 'css', 'attrs' => ['debounce' => 500]],
        'transform' => '${builder.transform}',
        'source' => '${builder.source}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                ['title' => 'Content', 'fields' => ['field_kind', 'label', 'field_required', 'field_placeholder', 'field_choices_text', 'field_default', 'field_accept_text', 'field_maxmb', 'field_multiple', 'field_maxfiles', 'help', 'field_id']],
                ['title' => 'Settings', 'fields' => ['margin_top', 'margin_bottom', 'visibility']],
                '${builder.advanced}',
            ],
        ],
    ],
];
