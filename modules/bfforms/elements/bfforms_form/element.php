<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Builder\Contained;

defined('ABSPATH') || defined('_JEXEC') || exit();

/*
 * Form element: the layout lives here (YOOtheme/UIkit), the processing in the bound form
 * plugin. `form` holds only the binding — never plugin config or secrets (spec §5, §8).
 */
return [
    'name' => 'bfforms_form',
    'title' => 'Bridged Form',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'container' => true,
    'width' => 500,
    'defaults' => [
        'form' => [
            'provider' => '',
            'id' => '',
            'key' => '',
            'hash' => '',
            'title' => '',
        ],
        'mode' => 'bridge',
        'embed_style' => 'uikit',
        'gap' => '',
        'row_gap' => '',
        'form_size' => '',
        'form_style' => '',
        'label_layout' => 'stacked',
        'show_required' => true,
        'label_button' => 'Send',
        'button_style' => 'primary',
        'button_fullwidth' => false,
        'message_success' => '',
    ],
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
    ],
    'transforms' => [
        'render' => function ($node) {
            // A form that cannot be prepared is not shown; the page around it is.
            return Contained::run('prepare.form', static function () use ($node): bool {
                $form = (array) ($node->props['form'] ?? []);

                // Customizer: a Gravity Forms form can move to the builder-first model (spec §7.7).
                $formId = (string) ($form['id'] ?? '');
                if ($formId !== '' && ($form['provider'] ?? '') === \Bfforms\Builder\FormWriters::LEGACY
                    && \YOOtheme\app(\Bfforms\Builder\FormWriters::class)->has(\Bfforms\Builder\FormWriters::LEGACY)
                    && \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer')) {
                    $store = \YOOtheme\app(\Bfforms\Builder\DefinitionStore::class);
                    $definition = $store->definitionFor(\Bfforms\Builder\FormWriters::LEGACY, $formId);
                    $node->convert = [
                        'definition' => $definition,
                        'title' => $definition !== null ? (string) (array_column($store->all(), 'title', 'id')[$definition] ?? '') : '',
                        'url' => $definition !== null ? $store->editUrl($definition) : $store->importUrl(\Bfforms\Builder\FormWriters::LEGACY, $formId),
                    ];
                }

                if (($node->props['mode'] ?? 'bridge') === 'embed') {
                    $styled = ($node->props['embed_style'] ?? 'uikit') === 'uikit';
                    $embed = \YOOtheme\app(\Bfforms\Catalog\FormCatalog::class)->embed(
                        (string) ($form['provider'] ?? ''),
                        (string) ($form['id'] ?? ''),
                        $styled ? [
                            'size' => (string) ($node->props['form_size'] ?? ''),
                            'style' => (string) ($node->props['form_style'] ?? ''),
                            'button' => (string) ($node->props['button_style'] ?? 'primary'),
                        ] : null,
                    );
                    if ($embed === null) {
                        return false;
                    }
                    $node->embed = $embed['html'];
                    $node->hints = $styled ? $embed['hints'] : null;

                    if ($styled) {
                        $metadata = \YOOtheme\app(\YOOtheme\Metadata::class);
                        $metadata->set('script:bfforms-embed', Assets::module('../../assets/js/bfforms-embed.js', __DIR__));
                        // The plugin's response box is mirrored into our uk-alert (bfforms-embed.js);
                        // its own visible copy is hidden. Its screen-reader live region is kept.
                        $metadata->set('style:bfforms-embed', '[data-bfforms-embed] [data-bfforms-response-hidden]{display:none!important}[data-bfforms-embed] label.uk-form-label br{display:none}');
                    }

                    return true;
                }

                // Nothing to render until a form is bound and synced, or once it is gone.
                if (empty($node->children)) {
                    return false;
                }
                $node->bridge = \YOOtheme\app(\Bfforms\Submit\FormRenderer::class)->prepare(
                    (string) ($form['provider'] ?? ''),
                    (string) ($form['id'] ?? ''),
                    (string) ($form['key'] ?? ''),
                    time(),
                );
                if ($node->bridge === null) {
                    return false;
                }
                $node->action = \YOOtheme\Url::route('bfforms/submit');

                \YOOtheme\app(\YOOtheme\Metadata::class)->set('script:bfforms', Assets::module('../../assets/js/bfforms.js', __DIR__));

                return true;
            }, false);
        },
    ],
    'fields' => [
        'form' => [
            'label' => 'Form',
            'description' => 'Pick a form from an installed form plugin, then sync its fields. The plugin keeps processing submissions (validation, notifications, entries, add-ons).',
            'type' => 'bfforms-source',
        ],
        'content' => [
            'label' => 'Fields',
            'description' => 'Fields come from the bound form. Reorder them and set their width here; add or remove fields in the form plugin and sync again.',
            'type' => 'content-items',
            'item' => 'bfforms_field',
            'title' => 'label',
        ],
        'mode' => [
            'label' => 'Mode',
            'description' => 'Bridge renders every field with UIkit. Embed outputs the plugin\'s own form markup (for features the bridge cannot render yet).',
            'type' => 'select',
            'options' => [
                'Bridge' => 'bridge',
                'Embed' => 'embed',
            ],
        ],
        'embed_style' => [
            'label' => 'Embed style',
            'description' => 'UIkit adds the theme\'s own input, button, label and alert classes to the plugin\'s markup. Plugin keeps its own CSS only.',
            'type' => 'select',
            'options' => [
                'UIkit (theme)' => 'uikit',
                'Plugin' => 'plugin',
            ],
            'show' => "mode == 'embed'",
        ],
        'message_success' => [
            'label' => 'Success message',
            'description' => 'Leave empty to show the form plugin\'s own confirmation message.',
            'type' => 'textarea',
            'attrs' => ['rows' => 3],
            'show' => "mode == 'bridge'",
        ],
        'label_layout' => [
            'label' => 'Labels',
            'type' => 'select',
            'options' => [
                'Stacked' => 'stacked',
                'Horizontal' => 'horizontal',
                'Hidden (placeholder only)' => 'hidden',
            ],
        ],
        'show_required' => [
            'type' => 'checkbox',
            'text' => 'Mark required fields with *',
        ],
        'gap' => [
            'label' => 'Column gap',
            'type' => 'select',
            'options' => [
                'Small' => 'small',
                'Medium' => 'medium',
                'Default' => '',
                'Large' => 'large',
            ],
        ],
        'row_gap' => [
            'label' => 'Row gap',
            'type' => 'select',
            'options' => [
                'Small' => 'small',
                'Medium' => 'medium',
                'Default' => '',
                'Large' => 'large',
            ],
        ],
        'form_size' => [
            'label' => 'Size',
            'type' => 'select',
            'options' => [
                'Small' => 'small',
                'Default' => '',
                'Large' => 'large',
            ],
        ],
        'form_style' => [
            'label' => 'Style',
            'type' => 'select',
            'options' => [
                'Default' => '',
                'Blank' => 'blank',
            ],
        ],
        'label_button' => [
            'label' => 'Button text',
            'attrs' => ['placeholder' => 'Send'],
        ],
        'button_style' => [
            'label' => 'Button style',
            'type' => 'select',
            'options' => [
                'Default' => 'default',
                'Primary' => 'primary',
                'Secondary' => 'secondary',
                'Danger' => 'danger',
                'Text' => 'text',
            ],
        ],
        'button_fullwidth' => [
            'type' => 'checkbox',
            'text' => 'Full width button',
        ],
        'position' => '${builder.position}',
        'position_left' => '${builder.position_left}',
        'position_right' => '${builder.position_right}',
        'position_top' => '${builder.position_top}',
        'position_bottom' => '${builder.position_bottom}',
        'position_z_index' => '${builder.position_z_index}',
        'margin_top' => '${builder.margin_top}',
        'margin_bottom' => '${builder.margin_bottom}',
        'maxwidth' => '${builder.maxwidth}',
        'maxwidth_breakpoint' => '${builder.maxwidth_breakpoint}',
        'block_align' => '${builder.block_align}',
        'block_align_breakpoint' => '${builder.block_align_breakpoint}',
        'block_align_fallback' => '${builder.block_align_fallback}',
        'animation' => '${builder.animation}',
        '_parallax_button' => '${builder._parallax_button}',
        'visibility' => '${builder.visibility}',
        'name' => '${builder.name}',
        'status' => '${builder.status}',
        'id' => '${builder.id}',
        'class' => '${builder.cls}',
        'attributes' => '${builder.attrs}',
        'css' => [
            'label' => 'CSS',
            'description' => 'Enter your own custom CSS. The following selectors will be prefixed automatically for this element: <code>.el-element</code>, <code>.el-item</code>, <code>.el-input</code>, <code>.el-button</code>',
            'type' => 'editor',
            'editor' => 'code',
            'mode' => 'css',
            'attrs' => [
                'debounce' => 500,
                'hints' => ['.el-element', '.el-item', '.el-input', '.el-button'],
            ],
        ],
        'transform' => '${builder.transform}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                [
                    'title' => 'Content',
                    'fields' => ['form', 'content', 'mode', 'embed_style', 'message_success'],
                ],
                [
                    'title' => 'Settings',
                    'fields' => [
                        [
                            'label' => 'Form',
                            'type' => 'group',
                            'divider' => true,
                            'fields' => ['label_layout', 'show_required', 'gap', 'row_gap', 'form_size', 'form_style'],
                        ],
                        [
                            'label' => 'Button',
                            'type' => 'group',
                            'divider' => true,
                            'fields' => ['label_button', 'button_style', 'button_fullwidth'],
                        ],
                        [
                            'label' => 'General',
                            'type' => 'group',
                            'fields' => [
                                'position',
                                'position_left',
                                'position_right',
                                'position_top',
                                'position_bottom',
                                'position_z_index',
                                'margin_top',
                                'margin_bottom',
                                'maxwidth',
                                'maxwidth_breakpoint',
                                'block_align',
                                'block_align_breakpoint',
                                'block_align_fallback',
                                'animation',
                                '_parallax_button',
                                'visibility',
                            ],
                        ],
                    ],
                ],
                '${builder.advanced}',
            ],
        ],
    ],
];
