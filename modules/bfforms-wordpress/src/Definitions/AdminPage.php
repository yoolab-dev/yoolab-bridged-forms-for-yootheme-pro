<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Definitions;

use Bfforms\Builder\FormWriter;
use Bfforms\Log;

/**
 * Appearance → Forms: the shared form definitions (spec §7.1). Lists each form with its Gravity
 * Forms form and the pages that place it; creates a form, or imports a Gravity Forms form, and
 * opens it in the builder.
 */
final class AdminPage
{
    public const SLUG = 'bfforms-forms';
    private const ACTION = 'bfforms_new_form';
    public const IMPORT = 'bfforms_import_form';

    public function __construct(private readonly WpDefinitionStore $store, private readonly FormWriter $writer) {}

    public function register(): void
    {
        $hook = add_theme_page(__('Forms', 'bfforms'), __('Forms', 'bfforms'), 'edit_theme_options', self::SLUG, [$this, 'render']);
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
                wp_die(esc_html__('Sorry, you are not allowed to import forms.', 'bfforms'), 403);
            }
            // importUrl() encodes it once (add_query_arg does not) and PHP decodes $_GET once.
            $return = wp_validate_redirect(wp_unslash((string) ($_GET['bfforms_return'] ?? '')), '');
            $this->import(sanitize_text_field(wp_unslash((string) $_GET['bfforms_import'])), $return);

            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        $import = isset($_POST['bfforms_import']);
        check_admin_referer($import ? self::IMPORT : self::ACTION);
        if (!current_user_can('edit_theme_options')) {
            wp_die(esc_html__('Sorry, you are not allowed to create forms.', 'bfforms'), 403);
        }
        if ($import) {
            $this->import(sanitize_text_field(wp_unslash((string) $_POST['bfforms_import'])));

            return;
        }
        $title = sanitize_text_field(wp_unslash((string) ($_POST['bfforms_title'] ?? '')));
        $id = $this->store->create($title !== '' ? $title : __('Untitled form', 'bfforms'));
        Log::write('info', ['event' => 'bfforms.definition.created', 'definition' => $id]);

        wp_safe_redirect((string) $this->store->editUrl((string) $id, $this->url()));
        exit;
    }

    private function import(string $formId, string $return = ''): void
    {
        $linked = $this->store->linked();
        if (isset($linked[$formId])) {
            // Already designed in the builder: open that definition instead of a second one.
            wp_safe_redirect((string) $this->store->editUrl($linked[$formId], $return !== '' ? $return : $this->url()));
            exit;
        }
        $form = ctype_digit($formId) ? $this->writer->describe($formId) : null;
        if ($form === null) {
            wp_die(esc_html__('This Gravity Forms form does not exist.', 'bfforms'), 404);
        }
        // The new definition becomes the one layout allowed to write this GF form. It is created
        // first, so a failed insert never leaves the form owned by a key no layout holds; a refused
        // claim removes it again.
        $formKey = bin2hex(random_bytes(8));
        $id = $this->store->import($form['title'] !== '' ? $form['title'] : sprintf(/* translators: %s: Gravity Forms form id */ __('Form %s', 'bfforms'), $formId), $formId, $form['pages'], $formKey);
        try {
            $this->writer->claim($formId, $formKey);
        } catch (\RuntimeException $e) {
            wp_delete_post((int) $id, true);
            Log::write('warning', ['event' => 'bfforms.definition.import_refused', 'form_id' => $formId, 'error' => $e->getMessage()]);
            wp_die(esc_html(str_replace('bfforms: ', '', $e->getMessage())), 403);
        }
        Log::write('info', ['event' => 'bfforms.definition.imported', 'definition' => $id, 'form_id' => $formId,
            'fields' => array_sum(array_map('count', $form['pages'])), 'pages' => count($form['pages'])]);

        wp_safe_redirect((string) $this->store->editUrl((string) $id, $return !== '' ? $return : $this->url()));
        exit;
    }

    public function render(): void
    {
        echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__('Forms', 'bfforms') . '</h1>';
        echo '<p>' . wp_kses(
            __('Each form is designed once in the YOOtheme builder and placed on any page with the <strong>Saved form</strong> element. Saving it creates and updates its Gravity Forms form; entries and notifications stay in Gravity Forms.', 'bfforms'),
            ['strong' => []],
        ) . '</p>';

        echo '<form method="post" style="margin:1em 0">';
        wp_nonce_field(self::ACTION);
        echo '<label for="bfforms-title" class="screen-reader-text">' . esc_html__('Form name', 'bfforms') . '</label>'
            . '<input id="bfforms-title" type="text" name="bfforms_title" class="regular-text" placeholder="' . esc_attr__('Form name', 'bfforms') . '" required> ';
        submit_button(__('New form', 'bfforms'), 'primary', 'submit', false);
        echo '</form>';

        // Gravity Forms forms not designed in the builder yet.
        $linked = $this->store->linked();
        $importable = array_filter($this->writer->forms(), static fn(array $f): bool => !isset($linked[$f['id']]));
        if ($importable !== []) {
            echo '<form method="post" style="margin:1em 0">';
            wp_nonce_field(self::IMPORT);
            echo '<label for="bfforms-import">' . esc_html__('Or import a Gravity Forms form:', 'bfforms') . '</label> <select id="bfforms-import" name="bfforms_import">';
            foreach ($importable as $f) {
                echo '<option value="' . esc_attr($f['id']) . '">' . esc_html($f['title'] . ' (#' . $f['id'] . ')') . '</option>';
            }
            echo '</select> ';
            submit_button(__('Import', 'bfforms'), 'secondary', 'submit', false);
            echo '<p class="description">' . esc_html__('Each field becomes an element in its own row, at its page; nothing changes in Gravity Forms until you edit and save the layout.', 'bfforms') . '</p></form>';
        }

        $all = $this->store->all();
        if ($all === []) {
            echo '<p>' . esc_html__('No forms yet.', 'bfforms') . '</p></div>';

            return;
        }

        $placements = $this->store->placements();
        $formIds = $this->store->formIds();
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Form', 'bfforms') . '</th><th>' . esc_html__('Gravity Forms', 'bfforms')
            . '</th><th>' . esc_html__('Placed on', 'bfforms') . '</th><th></th></tr></thead><tbody>';
        foreach ($all as ['id' => $id, 'title' => $title]) {
            $gfId = $formIds[$id] ?? '';
            echo '<tr><td><strong>' . esc_html($title) . '</strong></td><td>';
            if ($gfId !== '') {
                echo '<a href="' . esc_url(admin_url('admin.php?page=gf_edit_forms&id=' . rawurlencode($gfId))) . '">#' . esc_html($gfId) . '</a> · '
                    . '<a href="' . esc_url(admin_url('admin.php?page=gf_entries&id=' . rawurlencode($gfId))) . '">' . esc_html__('Entries', 'bfforms') . '</a>';
            } else {
                echo '<em>' . esc_html__('created on first save', 'bfforms') . '</em>';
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
                . esc_html__('Edit in builder', 'bfforms') . '</a></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function url(): string
    {
        return admin_url('themes.php?page=' . self::SLUG);
    }
}
