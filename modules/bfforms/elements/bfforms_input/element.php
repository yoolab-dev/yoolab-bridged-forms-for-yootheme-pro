<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriter;

/*
 * Form field (PoC) placed anywhere inside a Form (bfforms_canvas). Its core props (label,
 * required, placeholder, choices) are kept in sync with the Gravity Forms field both ways:
 * - load: values changed in GF since the last sync replace the element's, unless the builder
 *   changed that prop too (Canvas::merge; the builder wins);
 * - save: the Form's save transform writes the builder's changes into GF (GfFormWriter).
 */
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
                return;
            }
            $canvas = Canvas::ancestor($params['path'] ?? []);
            $formId = (string) ($canvas->props['form_id'] ?? '');
            $fieldId = (string) ($node->props['field_id'] ?? '');
            $remote = $canvas !== null ? \YOOtheme\app(FormWriter::class)->read($formId, $fieldId) : null;
            if ($remote === null) {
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
        },
    ],
    'fields' => [
        'field_kind' => [
            'label' => 'Type',
            'type' => 'select',
            'options' => [
                'Text' => 'text',
                'Email' => 'email',
                'Phone' => 'tel',
                'Website' => 'url',
                'Paragraph' => 'textarea',
                'Number' => 'number',
                'Drop-down' => 'select',
                'Radio buttons' => 'radio',
                'Checkboxes' => 'checkbox',
                'Consent' => 'consent',
                'Date' => 'date',
            ],
        ],
        'label' => ['label' => 'Label'],
        'field_required' => ['type' => 'checkbox', 'text' => 'Required'],
        'field_placeholder' => [
            'label' => 'Placeholder',
            'show' => "field_kind != 'radio' && field_kind != 'checkbox' && field_kind != 'consent'",
        ],
        'field_choices_text' => [
            'label' => 'Choices',
            'description' => 'One per line. Use "Label|value" for a value different from the label.',
            'type' => 'textarea',
            'attrs' => ['rows' => 5],
            'show' => "field_kind == 'select' || field_kind == 'radio' || field_kind == 'checkbox'",
        ],
        'help' => ['label' => 'Help text'],
        'field_id' => [
            'label' => 'Gravity Forms field',
            'description' => 'Set on save. Conditional logic, validation rules and everything else: edit this field in Gravity Forms.',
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
                ['title' => 'Content', 'fields' => ['field_kind', 'label', 'field_required', 'field_placeholder', 'field_choices_text', 'help', 'field_id']],
                ['title' => 'Settings', 'fields' => ['margin_top', 'margin_bottom', 'visibility']],
                '${builder.advanced}',
            ],
        ],
    ],
];
