<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Definitions;

use Bfforms\Value;
use Bfforms\Builder\FormWriters;
use Bfforms\I18n;
use Bfforms\Log;
use Bfforms\WordPress\Fluent\FluentFormWriter;

/**
 * Appearance → Forms: the shared form definitions (spec §7.1). Lists each form with its plugin
 * form (Gravity Forms, Contact Form 7, WPForms or Fluent Forms) and the pages that place it; creates a form in a chosen
 * plugin, or imports a plugin form, and opens it in the builder.
 */
final class AdminPage
{
    public const SLUG = 'bfforms-forms';
    private const ACTION = 'bfforms_new_form';
    public const IMPORT = 'bfforms_import_form';

    public function __construct(private readonly WpDefinitionStore $store, private readonly FormWriters $writers) {}

    public function register(): void
    {
        $hook = add_theme_page(__('Forms', 'yoolab-bridged-forms-for-yootheme-pro'), __('Forms', 'yoolab-bridged-forms-for-yootheme-pro'), 'edit_theme_options', self::SLUG, [$this, 'render']);
        if ($hook !== false) {
            add_action("load-{$hook}", [$this, 'handlePost']);
        }
    }

    public function handlePost(): void
    {
        // "Convert" on a 0.1.0 element (customizer): a signed GET link, see WpDefinitionStore::importUrl.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['bfforms_import'])) {
            check_admin_referer(self::IMPORT);
            if (!current_user_can('edit_theme_options')) {
                wp_die(esc_html__('Sorry, you are not allowed to import forms.', 'yoolab-bridged-forms-for-yootheme-pro'), 403);
            }
            // importUrl() encodes it once (add_query_arg does not) and PHP decodes $_GET once.
            $return = wp_validate_redirect(Value::text(wp_unslash($_GET['bfforms_return'] ?? '')), '');
            $this->import(sanitize_text_field(Value::text(wp_unslash($_GET['bfforms_import']))), $return);

            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        $import = isset($_POST['bfforms_import']);
        check_admin_referer($import ? self::IMPORT : self::ACTION);
        if (!current_user_can('edit_theme_options')) {
            wp_die(esc_html__('Sorry, you are not allowed to create forms.', 'yoolab-bridged-forms-for-yootheme-pro'), 403);
        }
        if ($import) {
            $this->import(sanitize_text_field(Value::text(wp_unslash($_POST['bfforms_import']))));

            return;
        }
        $title = sanitize_text_field(Value::text(wp_unslash($_POST['bfforms_title'] ?? '')));
        // Only a registered plugin; anything else leaves the choice to the first save (automatic).
        $provider = sanitize_key(Value::text(wp_unslash($_POST['bfforms_provider'] ?? '')));
        $provider = $this->writers->has($provider) ? $provider : '';
        $id = $this->store->create($title !== '' ? $title : __('Untitled form', 'yoolab-bridged-forms-for-yootheme-pro'), $provider);
        Log::write('info', ['event' => 'bfforms.definition.created', 'definition' => $id, 'provider' => $provider]);

        wp_safe_redirect((string) $this->store->editUrl((string) $id, $this->url()));
        exit;
    }

    /** @param string $ref FormWriters::ref() of the plugin form (a bare id: Gravity Forms) */
    private function import(string $ref, string $return = ''): void
    {
        [$provider, $formId] = FormWriters::parseRef($ref);
        $ref = FormWriters::ref($provider, $formId);
        $linked = $this->store->linked();
        if (isset($linked[$ref])) {
            // Already designed in the builder: open that definition instead of a second one.
            wp_safe_redirect((string) $this->store->editUrl($linked[$ref], $return !== '' ? $return : $this->url()));
            exit;
        }
        $writer = $this->writers->get($provider);
        $form = $this->writers->has($provider) && ctype_digit($formId) ? $writer->describe($formId) : null;
        if ($form === null) {
            wp_die(esc_html__('This form does not exist.', 'yoolab-bridged-forms-for-yootheme-pro'), 404);
        }
        // The new definition becomes the one layout allowed to write this plugin form. It is
        // created first, so a failed insert never leaves the form owned by a key no layout holds;
        // a refused claim removes it again.
        $formKey = bin2hex(random_bytes(8));
        $id = $this->store->import($form['title'] !== '' ? $form['title'] : sprintf(/* translators: %s: plugin form id */ __('Form %s', 'yoolab-bridged-forms-for-yootheme-pro'), $formId), $provider, $formId, $form['pages'], $formKey);
        try {
            $writer->claim($formId, $formKey);
        } catch (\RuntimeException $e) {
            wp_delete_post((int) $id, true);
            Log::write('warning', ['event' => 'bfforms.definition.import_refused', 'provider' => $provider, 'form_id' => $formId, 'error' => $e->getMessage()]);
            wp_die(esc_html(I18n::message(str_replace('bfforms: ', '', $e->getMessage()))), 403);
        }
        Log::write('info', ['event' => 'bfforms.definition.imported', 'definition' => $id, 'provider' => $provider, 'form_id' => $formId,
            'fields' => array_sum(array_map('count', $form['pages'])), 'pages' => count($form['pages'])]);

        wp_safe_redirect((string) $this->store->editUrl((string) $id, $return !== '' ? $return : $this->url()));
        exit;
    }

    public function render(): void
    {
        echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__('Forms', 'yoolab-bridged-forms-for-yootheme-pro') . '</h1>';
        echo '<p>' . wp_kses(
            __('Each form is designed once in the YOOtheme builder and placed on any page with the <strong>Saved form</strong> element. Saving it creates and updates its form in the form plugin (Gravity Forms, Contact Form 7, WPForms or Fluent Forms); entries, mail and notifications stay in that plugin.', 'yoolab-bridged-forms-for-yootheme-pro'),
            ['strong' => []],
        ) . '</p>';

        $fluent = $this->writers->get('fluentform');
        $old = $fluent instanceof FluentFormWriter ? $fluent->outdated() : '';
        if ($old !== '') {
            echo '<div class="notice notice-warning inline"><p>' . esc_html(I18n::message($old)) . ' <a href="' . esc_url(admin_url('plugins.php')) . '">' . esc_html__('Plugins', 'yoolab-bridged-forms-for-yootheme-pro') . '</a></p></div>';
        }

        echo '<form method="post" style="margin:1em 0">';
        wp_nonce_field(self::ACTION);
        echo '<label for="bfforms-title" class="screen-reader-text">' . esc_html__('Form name', 'yoolab-bridged-forms-for-yootheme-pro') . '</label>'
            . '<input id="bfforms-title" type="text" name="bfforms_title" class="regular-text" placeholder="' . esc_attr__('Form name', 'yoolab-bridged-forms-for-yootheme-pro') . '" required> ';
        $active = $this->writers->active();
        if (count($active) > 1) {
            echo '<label for="bfforms-provider" class="screen-reader-text">' . esc_html__('Form plugin', 'yoolab-bridged-forms-for-yootheme-pro') . '</label><select id="bfforms-provider" name="bfforms_provider">';
            foreach ($active as $writer) {
                echo '<option value="' . esc_attr($writer->provider()) . '">' . esc_html($writer->label()) . '</option>';
            }
            echo '</select> ';
        } elseif ($active !== []) {
            echo '<input type="hidden" name="bfforms_provider" value="' . esc_attr($active[0]->provider()) . '">';
        }
        submit_button(__('New form', 'yoolab-bridged-forms-for-yootheme-pro'), 'primary', 'submit', false);
        if ($active === []) {
            echo '<p class="description">' . esc_html__('Activate Gravity Forms, Contact Form 7, WPForms or Fluent Forms to save forms designed here.', 'yoolab-bridged-forms-for-yootheme-pro') . '</p>';
        }
        echo '</form>';

        // Plugin forms not designed in the builder yet, grouped by plugin.
        $linked = $this->store->linked();
        $groups = [];
        foreach ($active as $writer) {
            $forms = array_filter($writer->forms(), static fn(array $f): bool => !isset($linked[FormWriters::ref($writer->provider(), $f['id'])]));
            if ($forms !== []) {
                $groups[] = [$writer, $forms];
            }
        }
        if ($groups !== []) {
            echo '<form method="post" style="margin:1em 0">';
            wp_nonce_field(self::IMPORT);
            echo '<label for="bfforms-import">' . esc_html__('Or import a plugin form:', 'yoolab-bridged-forms-for-yootheme-pro') . '</label> <select id="bfforms-import" name="bfforms_import">';
            foreach ($groups as [$writer, $forms]) {
                echo '<optgroup label="' . esc_attr($writer->label()) . '">';
                foreach ($forms as $f) {
                    echo '<option value="' . esc_attr(FormWriters::ref($writer->provider(), $f['id'])) . '">' . esc_html($f['title'] . ' (#' . $f['id'] . ')') . '</option>';
                }
                echo '</optgroup>';
            }
            echo '</select> ';
            submit_button(__('Import', 'yoolab-bridged-forms-for-yootheme-pro'), 'secondary', 'submit', false);
            echo '<p class="description">' . esc_html__('Each field becomes an element in its own row, at its page; nothing changes in the plugin until you edit and save the layout.', 'yoolab-bridged-forms-for-yootheme-pro') . '</p></form>';
        }

        $all = $this->store->all();
        if ($all === []) {
            echo '<p>' . esc_html__('No forms yet.', 'yoolab-bridged-forms-for-yootheme-pro') . '</p></div>';

            return;
        }

        $placements = $this->store->placements();
        $formIds = $this->store->formIds();
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Form', 'yoolab-bridged-forms-for-yootheme-pro') . '</th><th>' . esc_html__('Form plugin', 'yoolab-bridged-forms-for-yootheme-pro')
            . '</th><th>' . esc_html__('Placed on', 'yoolab-bridged-forms-for-yootheme-pro') . '</th><th></th></tr></thead><tbody>';
        foreach ($all as ['id' => $id, 'title' => $title]) {
            $ref = $formIds[$id] ?? '';
            echo '<tr><td><strong>' . esc_html($title) . '</strong></td><td>';
            if ($ref !== '') {
                [$provider, $formId] = FormWriters::parseRef($ref);
                $writer = $this->writers->get($provider);
                $name = $writer->label() !== '' ? $writer->label() : $provider;
                $edit = $writer->editUrl($formId);
                $entries = $writer->entriesUrl($formId);
                echo esc_html($name) . ' ' . ($edit !== '' ? '<a href="' . esc_url($edit) . '">#' . esc_html($formId) . '</a>' : '#' . esc_html($formId))
                    . ($entries !== '' ? ' · <a href="' . esc_url($entries) . '">' . esc_html__('Entries', 'yoolab-bridged-forms-for-yootheme-pro') . '</a>' : '');
            } else {
                echo '<em>' . esc_html__('created on first save', 'yoolab-bridged-forms-for-yootheme-pro') . '</em>';
            }
            echo '</td><td>';
            $pages = $placements[$id] ?? [];
            if ($pages === []) {
                echo '—';
            }
            foreach ($pages as $i => $p) {
                echo ($i > 0 ? ', ' : '') . '<a href="' . esc_url((string) get_permalink($p)) . '">'
                    . esc_html($p->post_title !== '' ? $p->post_title : '#' . $p->ID) . '</a>';
            }
            echo '</td><td><a class="button" href="' . esc_url((string) $this->store->editUrl($id, $this->url())) . '">'
                . esc_html__('Edit in builder', 'yoolab-bridged-forms-for-yootheme-pro') . '</a></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function url(): string
    {
        return admin_url('themes.php?page=' . self::SLUG);
    }
}
