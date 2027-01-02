<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Builder\Canvas;
use Bfforms\Builder\Contained;
use Bfforms\Builder\DefinitionStore;

defined('ABSPATH') || defined('_JEXEC') || exit();

/*
 * Form placed on a page (spec §7.1, §7.2): a reference to a shared form definition. The page
 * stores only the definition id and page-level settings; the definition's Form canvas is injected
 * as this node's child while the page renders (preload, render context only: never written into
 * the page on save, never shown in the page's builder tree). Same pattern as the Global Block PoC.
 */
$options = ['Pick a form' => ''];
// The picker list is only needed in the customizer; element.php also loads on visitor requests.
if (\YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer')) {
    foreach (Contained::run('element.form_ref', static fn(): array => \YOOtheme\app(DefinitionStore::class)->all(), []) as ['id' => $id, 'title' => $title]) {
        $options["{$title} (#{$id})"] = $id;
    }
}

return [
    'name' => Canvas::REF,
    'title' => 'Saved form',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'width' => 500,
    'defaults' => ['definition' => '', 'message_success' => ''],
    'templates' => ['render' => __DIR__ . '/templates/template.php'],
    'transforms' => [
        'preload' => static function (object $node, array $params): void {
            Contained::run('prepare.form_ref', static function () use ($node, $params): void {
                if (($params['context'] ?? null) !== 'render') {
                    return;
                }
                $id = (string) ($node->props['definition'] ?? '');
                // A Form placed inside a form definition would render a form in a form.
                if ($id === '' || Canvas::ancestor($params['path'] ?? []) !== null) {
                    return;
                }
                $json = \YOOtheme\app(DefinitionStore::class)->layout($id);
                $layout = $json !== null ? json_decode($json) : null;
                $canvas = is_object($layout) ? Canvas::find($layout) : null;
                if ($canvas === null) {
                    $node->props['missing'] = true;

                    return;
                }
                // Page-level override of the success message.
                if (($node->props['message_success'] ?? '') !== '') {
                    // Stored props may be missing or decoded as an empty array.
                    $canvas->props = (object) ($canvas->props ?? []);
                    $canvas->props->message_success = $node->props['message_success'];
                }
                $node->children = [$canvas];
            });
        },
    ],
    'fields' => [
        'definition' => [
            'label' => 'Form',
            // The customizer translates the whole sentence: each language file has it once per place().
            'description' => 'Forms are designed once (' . \YOOtheme\app(DefinitionStore::class)->place() . ') and can be placed on any page. Editing a form changes it everywhere it is placed.',
            'type' => 'select',
            'options' => $options,
        ],
        'message_success' => [
            'label' => 'Success message on this page',
            'description' => 'Leave empty to use the form\'s own message.',
            'type' => 'textarea',
            'attrs' => ['rows' => 3],
        ],
        'margin_top' => '${builder.margin_top}',
        'margin_bottom' => '${builder.margin_bottom}',
        'maxwidth' => '${builder.maxwidth}',
        'block_align' => '${builder.block_align}',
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
                ['title' => 'Content', 'fields' => ['definition', 'message_success']],
                ['title' => 'Settings', 'fields' => ['margin_top', 'margin_bottom', 'maxwidth', 'block_align', 'visibility']],
                '${builder.advanced}',
            ],
        ],
    ],
];
