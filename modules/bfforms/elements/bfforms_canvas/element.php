<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriter;

/*
 * Builder-first form (PoC). Same container flags as the core Sublayout element (`fragment`):
 * its content is a nested builder layout. Form fields (bfforms_input) go in any of its rows and
 * columns, next to any other element; page breaks (bfforms_pagebreak) split it into steps.
 *
 * Saving the layout creates/updates the Gravity Forms form (save transform → FormWriter); GF
 * processes the submissions through the existing bridge (signed binding, submit route).
 */
return [
    'name' => Canvas::TYPE,
    'title' => 'Form',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'container' => true,
    'fragment' => true,
    'width' => 500,
    'defaults' => [
        'title' => '',
        'form_id' => '',
        'form_key' => '',
        'label_layout' => 'stacked',
        'show_required' => true,
        'form_size' => '',
        'form_style' => '',
        'label_button' => 'Send',
        'label_next' => 'Next',
        'label_back' => 'Back',
        'button_style' => 'primary',
        'message_success' => '',
    ],
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
    ],
    'transforms' => [
        // Every save of the layout (page, template, library): the form plugin follows the layout.
        'save' => function ($node) {
            $writer = \YOOtheme\app(FormWriter::class);
            $fields = Canvas::fields($node);
            if ($fields === [] && ($node->props['form_id'] ?? '') === '') {
                return;
            }
            if (($node->props['form_key'] ?? '') === '') {
                $node->props['form_key'] = bin2hex(random_bytes(8));
            }
            try {
                $result = $writer->sync((string) ($node->props['form_id'] ?? ''), (string) ($node->props['title'] ?? ''), $fields);
                $node->props['form_id'] = $result['id'];
                $node->props['sync_overwritten'] = $result['overwritten'];
                $unplaced = $result['unplaced'];
                // "Place unplaced fields": plugin fields with no element become Form field elements
                // in a new row at the end (ids and snapshot set, so the next sync sees them as synced).
                if (!empty($node->props['adopt_unplaced'])) {
                    $adopted = [];
                    $left = [];
                    foreach ($unplaced as $u) {
                        if ($u['kind'] === '') {
                            $left[] = $u;
                            continue;
                        }
                        $field = new \stdClass();
                        $field->type = Canvas::INPUT;
                        $field->props = ['field_kind' => $u['kind'], 'field_id' => $u['id']] + $u['core'] + [Canvas::SNAPSHOT => Canvas::encodeSnapshot($u['core'])];
                        Canvas::autoName($field);
                        $adopted[] = $field;
                    }
                    if ($adopted !== []) {
                        $column = new \stdClass();
                        $column->type = 'column';
                        $column->props = [];
                        $column->children = $adopted;
                        $row = new \stdClass();
                        $row->type = 'row';
                        $row->props = [];
                        $row->children = [$column];
                        $node->children[] = $row;
                    }
                    $unplaced = $left;
                    unset($node->props['adopt_unplaced']);
                }
                $node->props['sync_unplaced'] = $unplaced;
                unset($node->props['sync_error']);
                Log::write('info', ['event' => 'bfforms.canvas.synced', 'provider' => $writer->provider(), 'form_id' => $result['id'], 'fields' => count($fields), 'unplaced' => count($result['unplaced'])]);
            } catch (\Throwable $e) {
                // The layout still saves; the builder preview shows the error.
                $node->props['sync_error'] = $e->getMessage();
                Log::write('error', ['event' => 'bfforms.canvas.sync_failed', 'form_id' => (string) ($node->props['form_id'] ?? ''), 'error' => $e->getMessage()]);
            }
        },
        'render' => function ($node) {
            $writer = \YOOtheme\app(FormWriter::class);
            $node->bridge = \YOOtheme\app(\Bfforms\Submit\FormRenderer::class)->prepare(
                $writer->provider(),
                (string) ($node->props['form_id'] ?? ''),
                (string) ($node->props['form_key'] ?? ''),
                time(),
            );
            $node->action = \YOOtheme\Url::route('bfforms/submit');
            $node->editUrl = $writer->editUrl((string) ($node->props['form_id'] ?? ''));
            $metadata = \YOOtheme\app(\YOOtheme\Metadata::class);
            $metadata->set('script:bfforms', ['src' => \YOOtheme\Path::get('../../assets/js/bfforms.js', __DIR__), 'type' => 'module']);
            $metadata->set('script:bfforms-steps', ['src' => \YOOtheme\Path::get('../../assets/js/bfforms-steps.js', __DIR__), 'type' => 'module']);

            return true;
        },
    ],
    'fields' => [
        'title' => [
            'label' => 'Form name',
            'description' => 'Name of the Gravity Forms form created when you save. Fields, page breaks and their main options are kept in sync both ways; edit everything else (conditional logic, notifications, confirmations) in Gravity Forms.',
        ],
        'content' => [
            'label' => 'Content',
            'description' => 'Add Form field and Page break elements anywhere in this layout, next to any other element.',
            'type' => 'builder-fragment',
        ],
        'message_success' => [
            'label' => 'Success message',
            'description' => 'Leave empty to show the Gravity Forms confirmation.',
            'type' => 'textarea',
            'attrs' => ['rows' => 3],
        ],
        'adopt_unplaced' => [
            'type' => 'checkbox',
            'text' => 'On the next save, add the fields that exist only in Gravity Forms to this layout',
            'description' => 'They are added in a new row at the end. Fields of a type the builder does not design yet stay listed.',
        ],
        'label_layout' => [
            'label' => 'Labels',
            'type' => 'select',
            'options' => ['Stacked' => 'stacked', 'Horizontal' => 'horizontal', 'Hidden (placeholder only)' => 'hidden'],
        ],
        'show_required' => ['type' => 'checkbox', 'text' => 'Mark required fields with *'],
        'form_size' => ['label' => 'Size', 'type' => 'select', 'options' => ['Small' => 'small', 'Default' => '', 'Large' => 'large']],
        'form_style' => ['label' => 'Style', 'type' => 'select', 'options' => ['Default' => '', 'Blank' => 'blank']],
        'label_button' => ['label' => 'Send button', 'attrs' => ['placeholder' => 'Send']],
        'label_next' => ['label' => 'Next button', 'attrs' => ['placeholder' => 'Next']],
        'label_back' => ['label' => 'Back button', 'attrs' => ['placeholder' => 'Back']],
        'button_style' => [
            'label' => 'Button style',
            'type' => 'select',
            'options' => ['Default' => 'default', 'Primary' => 'primary', 'Secondary' => 'secondary', 'Danger' => 'danger', 'Text' => 'text'],
        ],
        'margin_top' => '${builder.margin_top}',
        'margin_bottom' => '${builder.margin_bottom}',
        'maxwidth' => '${builder.maxwidth}',
        'visibility' => '${builder.visibility}',
        'name' => '${builder.name}',
        'status' => '${builder.status}',
        'id' => '${builder.id}',
        'class' => '${builder.cls}',
        'attributes' => '${builder.attrs}',
        'css' => [
            'label' => 'CSS',
            'type' => 'editor',
            'editor' => 'code',
            'mode' => 'css',
            'attrs' => ['debounce' => 500],
        ],
        'transform' => '${builder.transform}',
        'source' => '${builder.source}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                ['title' => 'Content', 'fields' => ['title', 'content', 'message_success', 'adopt_unplaced']],
                [
                    'title' => 'Settings',
                    'fields' => [
                        ['label' => 'Fields', 'type' => 'group', 'divider' => true, 'fields' => ['label_layout', 'show_required', 'form_size', 'form_style']],
                        ['label' => 'Buttons', 'type' => 'group', 'divider' => true, 'fields' => ['label_button', 'label_next', 'label_back', 'button_style']],
                        ['label' => 'General', 'type' => 'group', 'fields' => ['margin_top', 'margin_bottom', 'maxwidth', 'visibility']],
                    ],
                ],
                '${builder.advanced}',
            ],
        ],
    ],
];
