<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Definitions;

use Bfforms\Builder\Canvas;
use Bfforms\Log;

/**
 * Appearance → Forms: the shared form definitions (spec §7.1). Lists each form with its Gravity
 * Forms form and the pages that place it; creates a form and opens it in the builder.
 */
final class AdminPage
{
    public const SLUG = 'bfforms-forms';
    private const ACTION = 'bfforms_new_form';

    public function __construct(private readonly WpDefinitionStore $store) {}

    public function register(): void
    {
        $hook = add_theme_page('Forms', 'Forms', 'edit_theme_options', self::SLUG, [$this, 'render']);
        if ($hook !== false) {
            add_action("load-{$hook}", [$this, 'handlePost']);
        }
    }

    public function handlePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        check_admin_referer(self::ACTION);
        if (!current_user_can('edit_theme_options')) {
            wp_die(esc_html('Sorry, you are not allowed to create forms.'), 403);
        }
        $title = sanitize_text_field(wp_unslash((string) ($_POST['bfforms_title'] ?? '')));
        $id = $this->store->create($title !== '' ? $title : 'Untitled form');
        Log::write('info', ['event' => 'bfforms.definition.created', 'definition' => $id]);

        wp_safe_redirect((string) $this->store->editUrl((string) $id, $this->url()));
        exit;
    }

    public function render(): void
    {
        echo '<div class="wrap"><h1 class="wp-heading-inline">Forms</h1>';
        echo '<p>Each form is designed once in the YOOtheme builder and placed on any page with the <strong>Form</strong> element. '
            . 'Saving it creates and updates its Gravity Forms form; entries and notifications stay in Gravity Forms.</p>';

        echo '<form method="post" style="margin:1em 0">';
        wp_nonce_field(self::ACTION);
        echo '<label for="bfforms-title" class="screen-reader-text">Form name</label>'
            . '<input id="bfforms-title" type="text" name="bfforms_title" class="regular-text" placeholder="Form name" required> ';
        submit_button('New form', 'primary', 'submit', false);
        echo '</form>';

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
