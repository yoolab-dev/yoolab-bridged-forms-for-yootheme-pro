<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Definitions;

use Bfforms\Builder\Canvas;
use Bfforms\Builder\DefinitionStore;
use YOOtheme\Url;

/**
 * Shared form definitions on WordPress (spec §7.1): one private post of type `bfforms_form` per
 * form. Its `post_content` holds the builder layout like a page (`<!-- {json} -->`); the YOOtheme
 * builder opens any singular post, so the definition is edited in the builder like a page.
 */
final class WpDefinitionStore implements DefinitionStore
{
    public const TYPE = 'bfforms_form';

    /** Registered on `init`: private, never in menus, search, feeds or sitemaps. */
    public static function register(): void
    {
        register_post_type(self::TYPE, [
            'label' => 'Forms',
            'public' => false,
            // The customizer previews the definition at its own URL (singular query).
            'publicly_queryable' => true,
            'exclude_from_search' => true,
            'show_ui' => false,
            'show_in_nav_menus' => false,
            'show_in_rest' => false,
            'has_archive' => false,
            'rewrite' => false,
            'query_var' => 'bfforms_form',
            'capability_type' => 'page',
            'map_meta_cap' => true,
            'supports' => ['title', 'editor', 'revisions'],
        ]);
    }

    public function all(): array
    {
        $out = [];
        foreach (get_posts(['post_type' => self::TYPE, 'post_status' => ['private', 'publish', 'draft'], 'numberposts' => 200, 'orderby' => 'date', 'order' => 'DESC']) as $post) {
            $out[] = ['id' => (string) $post->ID, 'title' => $post->post_title !== '' ? $post->post_title : '#' . $post->ID];
        }

        return $out;
    }

    public function layout(string $id): ?string
    {
        $post = $this->find($id);
        if ($post === null || !preg_match('/<!--\s*(\{.*\})\s*-->/s', $post->post_content, $m)) {
            return null;
        }

        return $m[1];
    }

    public function editUrl(string $id, string $return = ''): ?string
    {
        $post = $this->find($id);
        if ($post === null) {
            return null;
        }
        $params = ['site' => (string) get_permalink($post), 'section' => 'builder'];
        // Opened from a page's preview: come back to that page's builder.
        if ($return === '' && $post->ID !== get_queried_object_id()) {
            $return = $this->currentBuilder();
        }
        if ($return !== '') {
            $params['return'] = $return;
        }

        return Url::route('customizer', $params);
    }

    public function definitionFor(string $formId): ?string
    {
        return $formId !== '' ? ($this->linked()[$formId] ?? null) : null;
    }

    public function importUrl(string $formId): ?string
    {
        if (!ctype_digit($formId) || !current_user_can('edit_theme_options')) {
            return null;
        }
        $args = ['page' => AdminPage::SLUG, 'bfforms_import' => $formId];
        if (($return = $this->currentBuilder()) !== '') {
            $args['bfforms_return'] = rawurlencode($return);
        }

        // Raw URL (wp_nonce_url() returns it HTML-escaped; templates escape once).
        $args['_wpnonce'] = wp_create_nonce(AdminPage::IMPORT);

        return add_query_arg($args, admin_url('themes.php'));
    }

    /** Customizer URL of the page being previewed ('' outside a singular page). */
    private function currentBuilder(): string
    {
        return is_singular() && ($current = get_queried_object_id()) > 0
            ? Url::route('customizer', ['site' => (string) get_permalink($current), 'section' => 'builder'])
            : '';
    }

    /** Creates a definition with an empty Form canvas named like the form. */
    public function create(string $title): int
    {
        $id = wp_insert_post([
            'post_type' => self::TYPE,
            'post_status' => 'private',
            'post_title' => $title,
            'post_content' => wp_slash(Canvas::starter($title)),
        ], true);
        if ($id instanceof \WP_Error) {
            throw new \RuntimeException('bfforms: could not create the form definition: ' . $id->get_error_message());
        }

        return $id;
    }

    /**
     * Imports a plugin form as a definition (spec §7.6); the layout comes from Canvas::imported.
     *
     * @param list<list<array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type?: string}>> $pages
     */
    public function import(string $title, string $formId, array $pages, string $formKey): int
    {
        $id = wp_insert_post([
            'post_type' => self::TYPE,
            'post_status' => 'private',
            'post_title' => $title,
            'post_content' => wp_slash(Canvas::imported($title, $formId, $pages, $formKey)),
        ], true);
        if ($id instanceof \WP_Error) {
            throw new \RuntimeException("bfforms: could not import form {$formId}: " . $id->get_error_message());
        }

        return $id;
    }

    /**
     * Plugin form ids already designed by a definition (a form belongs to one definition only:
     * two layouts syncing into one form would overwrite each other).
     *
     * @return array<string, string> plugin form id => definition id
     */
    public function linked(): array
    {
        $out = [];
        foreach ($this->all() as ['id' => $id]) {
            $json = $this->layout($id);
            $layout = $json !== null ? json_decode($json) : null;
            $canvas = is_object($layout) ? Canvas::find($layout) : null;
            $formId = (string) ($canvas->props->form_id ?? '');
            if ($formId !== '') {
                $out[$formId] = $id;
            }
        }

        return $out;
    }

    /**
     * Pages and posts that place a definition (search in their builder layout).
     *
     * @return list<\WP_Post>
     */
    public function usedBy(string $id): array
    {
        global $wpdb;
        $like = '%' . $wpdb->esc_like('"definition":"' . $id . '"') . '%';
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('revision', %s) AND post_status <> 'trash' AND post_content LIKE %s",
            self::TYPE,
            $like,
        ));

        return array_values(array_filter(array_map(static fn($pid) => get_post((int) $pid), $ids)));
    }

    public function find(string $id): ?\WP_Post
    {
        $post = ctype_digit($id) ? get_post((int) $id) : null;

        return $post instanceof \WP_Post && $post->post_type === self::TYPE && $post->post_status !== 'trash' ? $post : null;
    }
}
