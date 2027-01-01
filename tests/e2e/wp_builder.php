<?php

/*
 * Creates one design per form plugin the way the builder does, saves it twice and places it on a
 * page; prints the result as JSON for e2e_wp.py. Run by WP-CLI: wp --user=admin eval-file -
 */

use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriters;
use Bfforms\WordPress\Definitions\WpDefinitionStore;
use YOOtheme\Builder;

use function YOOtheme\app;

$run = (string) time();
$store = app(WpDefinitionStore::class);
$writers = app(FormWriters::class);
$field = static fn(string $kind, array $props): object => (object) ['type' => Canvas::INPUT, 'props' => (object) (['field_kind' => $kind] + $props)];
$save = static function (int $id, object $layout): object {
    // What YOOtheme's save route does with a page: load with the save context, store the JSON.
    $node = app(Builder::class)->withParams(['context' => 'save'])->load(json_encode($layout));
    $json = json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    wp_update_post(['ID' => $id, 'post_content' => wp_slash("<!-- {$json} -->")]);

    return json_decode($json);
};

$out = ['probe_field' => isset(json_decode((string) json_encode(app(Builder::class)->getType(Canvas::TYPE)), true)['fields']['probe_list']), 'kinds' => $writers->kinds(), 'pages' => $writers->pages(), 'forms' => []];
foreach ($writers->active() as $writer) {
    $id = $store->create("E2E {$writer->label()} {$run}", $writer->provider());
    $layout = json_decode((string) app(Bfforms\Builder\DefinitionStore::class)->layout((string) $id) ?: preg_replace('/^<!--\s*|\s*-->$/', '', get_post($id)->post_content));
    // A setting an add-on put on the Form element (tests/e2e/event-probe).
    Canvas::find($layout)->props->probe_list = 'news';
    Canvas::find($layout)->children = [
        Canvas::row($field('text', ['label' => 'Name', 'field_required' => true])),
        Canvas::row($field('email', ['label' => 'Your email', 'field_required' => true])),
        Canvas::row($field('select', ['label' => 'Plan', 'field_choices_text' => "Basic\nPro"])),
        Canvas::row($field('consent', ['label' => 'I agree', 'field_required' => true])),
    ];
    $first = $save($id, $layout);
    $second = $save($id, $first);
    $a = Canvas::find($first)->props;
    $b = Canvas::find($second)->props;
    $advice = [];
    if ($writer->provider() === 'fluentform') {
        // Its notification is off in a new form: the builder says so, until somebody switches it on.
        $advice[] = array_column($writer->advice($b->form_id), 'text');
        foreach (\FluentForm\App\Models\FormMeta::where('form_id', $b->form_id)->where('meta_key', 'notifications')->get() as $row) {
            $row->value = wp_json_encode(['enabled' => true] + json_decode($row->value, true));
            $row->save();
        }
        $advice[] = array_column($writer->advice($b->form_id), 'text');
    }
    $page = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => "E2E page {$writer->provider()} {$run}", 'post_content' => wp_slash('<!-- ' . json_encode(['type' => 'layout', 'children' => [['type' => 'section', 'props' => new stdClass(), 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [['type' => Canvas::REF, 'props' => ['definition' => (string) $id]]]]]]]]]]) . ' -->')]);
    $out['forms'][] = [
        'provider' => $writer->provider(), 'definition' => $id, 'form' => $b->form_id ?? '', 'key' => $b->form_key ?? '', 'page' => get_permalink($page),
        'error' => $a->sync_error ?? $b->sync_error ?? '', 'notices' => $a->sync_notices ?? [],
        'stable' => ($a->form_id ?? '') === ($b->form_id ?? '-') && empty((array) ($b->sync_overwritten ?? [])),
        'mail' => $writer->provider() === 'cf7' && !empty($b->form_id) ? get_post_meta((int) $b->form_id, '_mail', true) : null,
        'advice' => $advice,
        'default_mail' => $writer->provider() === 'cf7' ? WPCF7_ContactFormTemplate::get_default('mail') : null,
    ];
}

if ($writers->has('cf7')) {
    // A person sends the mail to somebody else in Contact Form 7; the next fields still get into it. Their names are
    // kept from WordPress' own ("day") and from those of a plugin ("orders", as WooCommerce adds it).
    add_filter('query_vars', static fn(array $vars): array => [...$vars, 'orders']);
    $id = $store->create("E2E mail {$run}", 'cf7');
    $layout = json_decode((string) app(Bfforms\Builder\DefinitionStore::class)->layout((string) $id));
    Canvas::find($layout)->children = [Canvas::row($field('text', ['label' => 'City']))];
    $layout = $save($id, $layout);
    $form = (int) Canvas::find($layout)->props->form_id;
    $mail = get_post_meta($form, '_mail', true);
    wpcf7_save_contact_form(['id' => $form, 'mail' => ['recipient' => 'ana@example.com'] + $mail]);
    Canvas::find($layout)->children[] = Canvas::row($field('text', ['label' => 'Day']), $field('text', ['label' => 'Orders']));
    $layout = $save($id, $layout);
    $out['kept_mail'] = $mail = get_post_meta($form, '_mail', true);

    // Saved again in Contact Form 7 as it is (a browser sends other line ends), then with a text of their own.
    wpcf7_save_contact_form(['id' => $form, 'mail' => ['body' => str_replace("\n", "\r\n", $mail['body'])] + $mail]);
    Canvas::find($layout)->children[] = Canvas::row($field('tel', ['label' => 'Phone']));
    $layout = $save($id, $layout);
    $out['resaved_mail'] = $mail = get_post_meta($form, '_mail', true);
    wpcf7_save_contact_form(['id' => $form, 'mail' => ['body' => "Hello Ana,\r\n[city] wants [your-orders]."] + $mail]);
    Canvas::find($layout)->children[] = Canvas::row($field('text', ['label' => 'Company']));
    $layout = $save($id, $layout);
    $out['edited_mail'] = get_post_meta($form, '_mail', true);
    $out['edited_notices'] = Canvas::find($layout)->props->sync_notices;
}
echo json_encode($out);
