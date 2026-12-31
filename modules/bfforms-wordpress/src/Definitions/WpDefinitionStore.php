<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Definitions;

use Bfforms\WordPress\Database;
use Bfforms\Value;
use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriters;
use Bfforms\Builder\DefinitionStore;
use Bfforms\Guard;
use YOOtheme\Url;

/**
 * Shared form definitions on WordPress (spec §7.1): one private post of type `bfforms_form` per
 * form. Its `post_content` holds the builder layout like a page (`<!-- {json} -->`); the YOOtheme
 * builder opens any singular post, so the definition is edited in the builder like a page.
 */
final class WpDefinitionStore implements DefinitionStore
{
    public const TYPE = 'bfforms_form';

    /**
     * Post meta holding the plugin form a definition designs, as FormWriters::ref() (`cf7:1337`;
     * a bare id, indexed before 0.3.0, is a Gravity Forms form). Indexed on save.
     */
    public const FORM_META = '_bfforms_form_id';

    /** Option set once every definition saved before the index existed has been indexed. */
    private const INDEXED = 'bfforms_definitions_indexed';

    /** @var list<array{id: string, title: string}>|null */
    private ?array $all = null;

    /** @var array<string, string>|null definition id => plugin form ref */
    private ?array $formIds = null;

    /** Registered on `init`: private, never in menus, search, feeds or sitemaps. */
    public static function register(): void
    {
        register_post_type(self::TYPE, [
            'label' => __('Forms', 'yoolab-bridged-forms-for-yootheme-pro'),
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
        // Every save (YOOtheme's builder saves through wp_update_post) refreshes the form id index.
        add_action('save_post_' . self::TYPE, [self::class, 'index']);
    }

    /** Stores the plugin form the definition's canvas syncs into (removed when it has none). */
    public static function index(int $postId): void
    {
        // The design is saved already; the index is rebuilt by its next save.
        Guard::run('index', static fn() => self::indexOne($postId));
    }

    private static function indexOne(int $postId): void
    {
        $post = get_post($postId);
        if (!$post instanceof \WP_Post || $post->post_type !== self::TYPE) {
            return;
        }
        $ref = self::refOf($post->post_content);
        if ($ref !== '') {
            update_post_meta($postId, self::FORM_META, $ref);
        } elseif ($postId > 0) {
            delete_post_meta($postId, self::FORM_META);
        }
    }

    /** Plugin form ref of the Form canvas in a stored layout ('' when none). */
    private static function refOf(string $content): string
    {
        $props = Canvas::settings(preg_match('/<!--\s*(\{.*\})\s*-->/s', $content, $m) ? json_decode($m[1]) : null);
        $formId = Value::text($props['form_id'] ?? '');
        if ($formId === '') {
            return '';
        }
        $provider = Value::text($props['synced_provider'] ?? '');

        return FormWriters::ref($provider !== '' ? $provider : FormWriters::LEGACY, $formId);
    }

    public function place(): string
    {
        return 'Appearance → Forms';
    }

    public function all(): array
    {
        if ($this->all === null) {
            $wpdb = Database::get();
            // Ids and titles only: no post content, meta or term caches.
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_title FROM %i WHERE post_type = %s AND post_status IN ('private', 'publish', 'draft') ORDER BY post_date DESC, ID DESC",
                $wpdb->posts,
                self::TYPE,
            ));
            $this->all = [];
            foreach (Value::maps($rows) as $row) {
                $id = Value::text($row['ID'] ?? '');
                $title = Value::text($row['post_title'] ?? '');
                $this->all[] = ['id' => $id, 'title' => $title !== '' ? $title : '#' . $id];
            }
        }

        return $this->all;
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

    public function definitionFor(string $provider, string $formId): ?string
    {
        return $formId !== '' ? ($this->linked()[FormWriters::ref($provider, $formId)] ?? null) : null;
    }

    public function importUrl(string $provider, string $formId): ?string
    {
        if (!ctype_digit($formId) || !preg_match('/^[a-z0-9]+$/', $provider) || !current_user_can('edit_theme_options')) {
            return null;
        }
        $args = ['page' => AdminPage::SLUG, 'bfforms_import' => FormWriters::ref($provider, $formId)];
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

    /** Creates a definition with an empty Form canvas named like the form, bound to $provider ('' = automatic). */
    public function create(string $title, string $provider = ''): int
    {
        $id = wp_insert_post([
            'post_type' => self::TYPE,
            'post_status' => 'private',
            'post_title' => wp_slash($title),
            'post_content' => wp_slash(Canvas::starter($title, $provider)),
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
    public function import(string $title, string $provider, string $formId, array $pages, string $formKey): int
    {
        $id = wp_insert_post([
            'post_type' => self::TYPE,
            'post_status' => 'private',
            'post_title' => wp_slash($title),
            'post_content' => wp_slash(Canvas::imported($title, $provider, $formId, $pages, $formKey)),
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
     * @return array<string, string> plugin form ref (FormWriters::ref) => definition id
     */
    public function linked(): array
    {
        // Oldest first, so the newest wins if two definitions ever point at one form.
        $out = [];
        foreach ($this->formIds() as $definition => $ref) {
            $out[$ref] = (string) $definition;
        }

        return $out;
    }

    /**
     * Plugin form of every definition that has one.
     *
     * @return array<string, string> definition id => plugin form ref (FormWriters::ref), oldest definition first
     */
    public function formIds(): array
    {
        if ($this->formIds !== null) {
            return $this->formIds;
        }
        if (!get_option(self::INDEXED)) {
            // Definitions saved before the index existed: index them once.
            foreach ($this->all() as ['id' => $id]) {
                self::index((int) $id);
            }
            update_option(self::INDEXED, 1, false);
        }
        $wpdb = Database::get();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.post_id, m.meta_value FROM %i m JOIN %i p ON p.ID = m.post_id
             WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status IN ('private', 'publish', 'draft') ORDER BY p.post_date ASC, p.ID ASC",
            $wpdb->postmeta,
            $wpdb->posts,
            self::FORM_META,
            self::TYPE,
        ));
        $this->formIds = [];
        foreach (Value::maps($rows) as $row) {
            // A bare id was indexed before 0.3.0: a Gravity Forms form.
            $this->formIds[Value::text($row['post_id'] ?? '')] = FormWriters::ref(...FormWriters::parseRef(Value::text($row['meta_value'] ?? '')));
        }

        return $this->formIds;
    }

    /**
     * Pages and posts that place each definition, from one scan of the stored builder layouts.
     *
     * @return array<string, list<\WP_Post>> definition id => posts placing it
     */
    public function placements(): array
    {
        $wpdb = Database::get();
        $like = '%' . $wpdb->esc_like('"type":"' . Canvas::REF . '"') . '%';
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM %i WHERE post_type NOT IN ('revision', %s) AND post_status <> 'trash' AND post_content LIKE %s",
            $wpdb->posts,
            self::TYPE,
            $like,
        ));
        $out = [];
        foreach ($ids as $pid) {
            $post = get_post(Value::int($pid));
            $layout = $post instanceof \WP_Post && preg_match('/<!--\s*(\{.*\})\s*-->/s', $post->post_content, $m) ? json_decode($m[1]) : null;
            if (!is_object($layout)) {
                continue;
            }
            foreach (array_unique(Canvas::references($layout)) as $definition) {
                $out[$definition][] = $post;
            }
        }

        return $out;
    }

    public function find(string $id): ?\WP_Post
    {
        $post = ctype_digit($id) ? get_post((int) $id) : null;

        return $post instanceof \WP_Post && $post->post_type === self::TYPE && $post->post_status !== 'trash' ? $post : null;
    }
}
