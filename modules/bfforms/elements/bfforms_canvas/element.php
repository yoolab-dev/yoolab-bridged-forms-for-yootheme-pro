<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Builder\Canvas;
use Bfforms\Builder\Contained;
use Bfforms\Builder\FormAdvisor;
use Bfforms\Builder\FormWriters;
use Bfforms\Builder\SyncedForm;

defined('ABSPATH') || defined('_JEXEC') || exit();

/*
 * Builder-first form (PoC). Same container flags as the core Sublayout element (`fragment`):
 * its content is a nested builder layout. Form fields (bfforms_input) go in any of its rows and
 * columns, next to any other element; page breaks (bfforms_pagebreak) split it into steps.
 *
 * Saving the layout creates/updates the plugin form (save transform → FormWriter, one plugin per
 * form: Gravity Forms, Contact Form 7, WPForms or Fluent Forms); the plugin processes the submissions through the existing bridge (signed binding, submit route).
 */
// This file is also read on every page that shows the form.
$plugins = Contained::run('element.canvas', static fn(): array => \YOOtheme\app(FormWriters::class)->options(), []);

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
        'provider' => '',
        'form_id' => '',
        'form_key' => '',
        'label_layout' => 'stacked',
        'show_required' => true,
        'form_size' => '',
        'form_style' => '',
        'button_style' => 'primary',
        'message_success' => '',
    ],
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
    ],
    'transforms' => [
        // Every save of the layout (page, template, library): the form plugin follows the layout.
        'save' => function ($node, array $params = []) {
            if (Canvas::isAutosave($params)) {
                return;
            }
            // A Form inside another Form is never synced (nor rendered, below): nested <form>.
            if (Canvas::ancestor($params['path'] ?? []) !== null) {
                return;
            }
            $provider = '';
            try {
                $writers = \YOOtheme\app(FormWriters::class);
                $fields = Canvas::fields($node);
                if ($fields === [] && ($node->props['form_id'] ?? '') === '') {
                    return;
                }
                $provider = $writers->providerOf((array) $node->props);
                if ($writers->current((array) $node->props)->provider() !== $provider) {
                    // Another plugin picked (spec 0.3.0 D1): a new form there; the old one stays.
                    Canvas::unbind($node, $fields);
                }
                $writer = $writers->get($provider);
                if (($node->props['form_key'] ?? '') === '') {
                    $node->props['form_key'] = bin2hex(random_bytes(8));
                }
                $result = $writer->sync((string) ($node->props['form_id'] ?? ''), (string) ($node->props['title'] ?? ''), $fields, (string) $node->props['form_key']);
                $node->props['form_id'] = $result['id'];
                $node->props['synced_provider'] = $writer->provider();
                $node->props['sync_overwritten'] = $result['overwritten'];
                $node->props['sync_notices'] = $result['notices'];
                $unplaced = $result['unplaced'];
                // "Place unplaced fields": plugin fields with no element become elements in a new
                // row at the end (Form field, or Plugin field for a kind the builder does not model).
                if (!empty($node->props['adopt_unplaced'])) {
                    if ($unplaced !== []) {
                        $node->children[] = Canvas::row(...array_map(Canvas::element(...), $unplaced));
                    }
                    $unplaced = [];
                    unset($node->props['adopt_unplaced']);
                }
                $node->props['sync_unplaced'] = $unplaced;
                unset($node->props['sync_error']);
                Log::write('info', ['event' => 'bfforms.canvas.synced', 'provider' => $writer->provider(), 'form_id' => $result['id'], 'fields' => count($fields), 'unplaced' => count($result['unplaced'])]);
            } catch (\Throwable $e) {
                // The layout still saves; the builder preview shows the error.
                $node->props['sync_error'] = $e->getMessage();
                Log::write('error', ['event' => 'bfforms.canvas.sync_failed', 'provider' => $provider, 'form_id' => (string) ($node->props['form_id'] ?? ''), 'error' => $e->getMessage()]);

                return;
            }
            // The form is written: a fault from here on must not stop the page from being saved.
            Contained::run('synced', static fn() => Events::synced(SyncedForm::of($writer, $result['id'], $node)));
        },
        'render' => function ($node, array $params = []) {
            // A form that cannot be prepared is not shown; the page around it is.
            return Contained::run('prepare.canvas', static function () use ($node, $params): bool {
                if (Canvas::ancestor($params['path'] ?? []) !== null) {
                    return false;
                }
                $writer = \YOOtheme\app(FormWriters::class)->current((array) $node->props);
                $node->bridge = \YOOtheme\app(\Bfforms\Submit\FormRenderer::class)->prepare(
                    $writer->provider(),
                    (string) ($node->props['form_id'] ?? ''),
                    (string) ($node->props['form_key'] ?? ''),
                    time(),
                );
                $node->action = \YOOtheme\Url::route('bfforms/submit');
                $node->editUrl = $writer->editUrl((string) ($node->props['form_id'] ?? ''));
                $node->pluginName = $writer->label();
                // For the editor only: what the plugin's form needs now, mail that is switched off for one.
                $node->advice = $writer instanceof FormAdvisor && \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer')
                    ? Contained::run('advice.canvas', static fn(): array => $writer->advice((string) ($node->props['form_id'] ?? '')), [])
                    : [];
                $metadata = \YOOtheme\app(\YOOtheme\Metadata::class);
                $metadata->set('script:bfforms', Assets::module('../../assets/js/bfforms.js', __DIR__));
                $metadata->set('script:bfforms-steps', Assets::module('../../assets/js/bfforms-steps.js', __DIR__));
                $metadata->set('script:bfforms-logic', Assets::module('../../assets/js/bfforms-logic.js', __DIR__));

                return true;
            }, false);
        },
    ],
    'fields' => [
        'title' => [
            'label' => 'Form name',
            'description' => 'Name of the form created in the form plugin when you save. Fields, page breaks and their main options are kept in sync both ways; edit everything else (conditional logic, notifications, mail, confirmations) in the plugin.',
        ],
        'provider' => [
            'label' => 'Form plugin',
            'description' => 'The plugin that stores this form and processes its submissions. Picking another plugin creates a new form there on the next save; the old one is kept.',
            'type' => 'select',
            'options' => ['Automatic' => ''] + $plugins,
        ],
        'content' => [
            'label' => 'Content',
            'description' => 'Add Form field and Page break elements anywhere in this layout, next to any other element.',
            'type' => 'builder-fragment',
        ],
        'message_success' => [
            'label' => 'Success message',
            'description' => 'Leave empty to show the confirmation set in the form plugin.',
            'type' => 'textarea',
            'attrs' => ['rows' => 3],
        ],
        'adopt_unplaced' => [
            'type' => 'checkbox',
            'text' => 'On the next save, add the fields that exist only in the form plugin to this layout',
            'description' => 'They are added in a new row at the end. A field of a type the builder does not design becomes a Plugin field: it keeps its place, and is edited in the plugin.',
        ],
        'label_layout' => [
            'label' => 'Labels',
            'type' => 'select',
            'options' => ['Stacked' => 'stacked', 'Horizontal' => 'horizontal', 'Hidden (placeholder only)' => 'hidden'],
        ],
        'show_required' => ['type' => 'checkbox', 'text' => 'Mark required fields with *'],
        'form_size' => ['label' => 'Size', 'type' => 'select', 'options' => ['Small' => 'small', 'Default' => '', 'Large' => 'large']],
        'form_style' => ['label' => 'Style', 'type' => 'select', 'options' => ['Default' => '', 'Blank' => 'blank']],
        'label_button' => ['label' => 'Send button', 'description' => 'Leave these texts empty to show them in the language of the page.', 'attrs' => ['placeholder' => 'Send']],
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
                ['title' => 'Content', 'fields' => ['title', 'provider', 'content', 'message_success', 'adopt_unplaced']],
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
