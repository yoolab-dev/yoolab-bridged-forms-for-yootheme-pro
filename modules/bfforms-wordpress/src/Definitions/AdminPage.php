<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Definitions;

use Bfforms\Builder\Canvas;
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
        $hook = add_theme_page('Forms', 'Forms', 'edit_theme_options', self::SLUG, [$this, 'render']);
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
                wp_die(esc_html('Sorry, you are not allowed to import forms.'), 403);
            }
            $return = wp_validate_redirect(rawurldecode(wp_unslash((string) ($_GET['bfforms_return'] ?? ''))), '');
            $this->import(sanitize_text_field(wp_unslash((string) $_GET['bfforms_import'])), $return);

            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        $import = isset($_POST['bfforms_import']);
        check_admin_referer($import ? self::IMPORT : self::ACTION);
        if (!current_user_can('edit_theme_options')) {
            wp_die(esc_html('Sorry, you are not allowed to create forms.'), 403);
        }
        if ($import) {
            $this->import(sanitize_text_field(wp_unslash((string) $_POST['bfforms_import'])));

            return;
        }
        $title = sanitize_text_field(wp_unslash((string) ($_POST['bfforms_title'] ?? '')));
        $id = $this->store->create($title !== '' ? $title : 'Untitled form');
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
            wp_die(esc_html('This Gravity Forms form does not exist.'), 404);
        }
        // The new definition becomes the one layout allowed to write this GF form.
        $formKey = bin2hex(random_bytes(8));
        try {
            $this->writer->claim($formId, $formKey);
        } catch (\RuntimeException $e) {
            Log::write('warning', ['event' => 'bfforms.definition.import_refused', 'form_id' => $formId, 'error' => $e->getMessage()]);
            wp_die(esc_html(str_replace('bfforms: ', '', $e->getMessage())), 403);
        }
        $id = $this->store->import($form['title'] !== '' ? $form['title'] : 'Form ' . $formId, $formId, $form['pages'], $formKey);
        Log::write('info', ['event' => 'bfforms.definition.imported', 'definition' => $id, 'form_id' => $formId,
            'fields' => array_sum(array_map('count', $form['pages'])), 'pages' => count($form['pages'])]);

        wp_safe_redirect((string) $this->store->editUrl((string) $id, $return !== '' ? $return : $this->url()));
        exit;
    }

    public function render(): void
    {
        echo '<div class="wrap"><h1 class="wp-heading-inline">Forms</h1>';
        echo '<p>Each form is designed once in the YOOtheme builder and placed on any page with the <strong>Saved form</strong> element. '
            . 'Saving it creates and updates its Gravity Forms form; entries and notifications stay in Gravity Forms.</p>';

        echo '<form method="post" style="margin:1em 0">';
        wp_nonce_field(self::ACTION);
        echo '<label for="bfforms-title" class="screen-reader-text">Form name</label>'
            . '<input id="bfforms-title" type="text" name="bfforms_title" class="regular-text" placeholder="Form name" required> ';
        submit_button('New form', 'primary', 'submit', false);
        echo '</form>';

        // Gravity Forms forms not designed in the builder yet.
        $linked = $this->store->linked();
        $importable = array_filter($this->writer->forms(), static fn(array $f): bool => !isset($linked[$f['id']]));
        if ($importable !== []) {
            echo '<form method="post" style="margin:1em 0">';
            wp_nonce_field(self::IMPORT);
            echo '<label for="bfforms-import">Or import a Gravity Forms form:</label> <select id="bfforms-import" name="bfforms_import">';
            foreach ($importable as $f) {
                echo '<option value="' . esc_attr($f['id']) . '">' . esc_html($f['title'] . ' (#' . $f['id'] . ')') . '</option>';
            }
            echo '</select> ';
            submit_button('Import', 'secondary', 'submit', false);
            echo '<p class="description">Each field becomes an element in its own row, at its page; nothing changes in Gravity Forms until you edit and save the layout.</p></form>';
        }

        $all = $this->store->all();
        if ($all === []) {
            echo '<p>No forms yet.</p></div>';

            return;
        }

        echo '<table class="widefat striped"><thead><tr><th>Form</th><th>Gravity Forms</th><th>Placed on</th><th></th></tr></thead><tbody>';
        foreach ($all as ['id' => $id, 'title' => $title]) {
            $gfId = $this->gfFormId($id);
            $pages = array_map(
                static fn(\WP_Post $p): string => '<a href="' . esc_url((string) get_permalink($p)) . '">' . esc_html($p->post_title !== '' ? $p->post_title : '#' . $p->ID) . '</a>',
                $this->store->usedBy($id),
            );
            $gf = $gfId !== ''
                ? '<a href="' . esc_url(admin_url('admin.php?page=gf_edit_forms&id=' . rawurlencode($gfId))) . '">#' . esc_html($gfId) . '</a>'
                . ' · <a href="' . esc_url(admin_url('admin.php?page=gf_entries&id=' . rawurlencode($gfId))) . '">Entries</a>'
                : '<em>created on first save</em>';
            echo '<tr><td><strong>' . esc_html($title) . '</strong></td><td>' . $gf . '</td><td>'
                . ($pages !== [] ? implode(', ', $pages) : '—') . '</td><td><a class="button" href="'
                . esc_url((string) $this->store->editUrl($id, $this->url())) . '">Edit in builder</a></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function gfFormId(string $id): string
    {
        $json = $this->store->layout($id);
        $layout = $json !== null ? json_decode($json) : null;
        $canvas = is_object($layout) ? Canvas::find($layout) : null;

        return (string) ($canvas->props->form_id ?? '');
    }

    private function url(): string
    {
        return admin_url('themes.php?page=' . self::SLUG);
    }
}
