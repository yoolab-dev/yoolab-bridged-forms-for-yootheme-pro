<?php

/*
 * The pages the browser, fault, upgrade and load tests visit; prints {name: address} as JSON.
 * Run by WP-CLI: wp --user=admin eval-file - < wp_pages.php
 *
 *   <provider>  a form designed in the builder: two steps where the plugin has them, and in Gravity Forms and Fluent
 *               Forms a field shown by a rule
 *   bridge      a Contact Form 7 form of every field type, bound to the Bridged Form element (e2e_http.py)
 *   embed       the same form in embed mode
 *   ffembed     a Fluent Forms form in embed mode
 */

use Bfforms\Builder\Canvas;
use Bfforms\Builder\DefinitionStore;
use Bfforms\Builder\FormWriters;
use Bfforms\Catalog\FormCatalog;
use YOOtheme\Builder;

use function YOOtheme\app;

$page = static function (string $name, array $element): string {
    foreach (get_posts(['name' => "e2e-{$name}", 'post_type' => 'page', 'post_status' => 'any']) as $old) {
        wp_delete_post($old->ID, true);
    }
    $column = ['type' => 'column', 'props' => new stdClass(), 'children' => [$element]];
    $layout = ['type' => 'layout', 'children' => [['type' => 'section', 'props' => new stdClass(), 'children' => [['type' => 'row', 'children' => [$column]]]]]];

    return get_permalink(wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => "E2E {$name}", 'post_name' => "e2e-{$name}", 'post_content' => wp_slash('<!-- ' . json_encode($layout) . ' -->')]));
};
$field = static fn(string $kind, array $props): object => (object) ['type' => Canvas::INPUT, 'props' => (object) (['field_kind' => $kind] + $props)];
$out = [];

foreach (app(FormWriters::class)->active() as $writer) {
    $store = app(DefinitionStore::class);
    $id = $store->create("E2E browser {$writer->label()}", $writer->provider());
    $layout = json_decode(preg_replace('/^<!--\s*|\s*-->$/', '', get_post((int) $id)->post_content));
    Canvas::find($layout)->children = [
        Canvas::row($field('email', ['label' => 'Your email', 'field_required' => true])),
        Canvas::row($field('select', ['label' => 'Plan', 'field_choices_text' => "Basic\nPro"])),
        Canvas::row($field('text', ['label' => 'Company'])),
        ...($writer->pages() ? [Canvas::row((object) ['type' => Canvas::BREAK, 'props' => new stdClass()])] : []),
        Canvas::row($field('textarea', ['label' => 'Message', 'field_required' => true])),
    ];
    $json = json_encode(app(Builder::class)->withParams(['context' => 'save'])->load(json_encode($layout)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    wp_update_post(['ID' => $id, 'post_content' => wp_slash("<!-- {$json} -->")]);
    $props = Canvas::find(json_decode($json))->props;
    if (!empty($props->sync_error)) {
        throw new RuntimeException($props->sync_error);
    }
    if ($writer->provider() === 'gf') {
        $form = GFAPI::get_form($props->form_id);
        $ids = array_column(array_map(static fn($f): array => ['label' => $f->label, 'id' => $f->id], $form['fields']), 'id', 'label');
        foreach ($form['fields'] as $f) {
            if ($f->label === 'Company') {
                $f->conditionalLogic = ['actionType' => 'show', 'logicType' => 'all', 'rules' => [['fieldId' => (string) $ids['Plan'], 'operator' => 'is', 'value' => 'Pro']]];
            }
        }
        GFAPI::update_form($form);
    }
    if ($writer->provider() === 'fluentform') {
        $form = \FluentForm\App\Models\Form::find((int) $props->form_id);
        $fields = json_decode($form->form_fields, true);
        foreach ($fields['fields'] as &$f) {
            if ($f['settings']['label'] === 'Company') {
                $f['settings']['conditional_logics'] = ['type' => 'any', 'status' => true, 'conditions' => [['field' => 'plan', 'operator' => '=', 'value' => 'Pro']]];
            }
        }
        unset($f);
        (new \FluentForm\App\Services\Form\FormService())->update(['form_id' => $form->id, 'title' => $form->title, 'formFields' => wp_json_encode($fields)]);
        $out['ffembed'] = $page('ffembed', ['type' => 'bfforms_form', 'props' => ['form' => ['provider' => 'fluentform', 'id' => (string) $form->id, 'key' => 'e2effembed', 'title' => $form->title], 'mode' => 'embed']]);
    }
    $out[$writer->provider()] = $page($writer->provider(), ['type' => Canvas::REF, 'props' => ['definition' => (string) $id]]);
}

foreach (get_posts(['post_type' => 'wpcf7_contact_form', 'title' => 'E2E every field', 'numberposts' => -1]) as $old) {
    wp_delete_post($old->ID, true);
}
$cf7 = WPCF7_ContactForm::get_template(['title' => 'E2E every field']);
$cf7->set_properties(['form' => <<<'CF7'
    <label>Name [text* your-name placeholder "Your full name"]</label>
    <label>Email [email* your-email]</label>
    [tel your-phone maxlength:20]
    [select* topic first_as_label "Choose a topic" "Sales" "Support"]
    [checkbox interests "Design" "Code"]
    [checkbox newsletter exclusive "Yes"]
    [radio plan default:1 "Free" "Pro"]
    [textarea* your-message minlength:10 maxlength:2000]
    [number quantity min:1 max:10]
    [acceptance consent] I agree to the <a href="/privacy">privacy policy</a>. [/acceptance]
    [hidden source "landing"]
    [file attachment limit:2mb filetypes:pdf]
    [submit "Send"]
    CF7]);
$formId = (string) $cf7->save();
$schema = app(FormCatalog::class)->schema('cf7', $formId);
// The props "Sync fields" copies in the customizer (customizer.js, bindingProps).
$children = array_map(static fn(array $f): array => ['type' => 'bfforms_field', 'props' => [
    'label' => $f['label'], 'field_id' => $f['id'], 'field_type' => $f['type'], 'field_label' => $f['label'], 'field_required' => $f['required'],
    'field_multiple' => $f['multiple'], 'field_choices' => $f['choices'], 'field_placeholder' => $f['placeholder'], 'field_default' => $f['default'],
]], $schema['fields']);
$form = ['provider' => 'cf7', 'id' => $formId, 'key' => 'e2ebridge', 'hash' => $schema['hash'], 'title' => 'E2E every field'];
$out['bridge'] = $page('bridge', ['type' => 'bfforms_form', 'props' => ['form' => $form], 'children' => $children]);
$out['embed'] = $page('embed', ['type' => 'bfforms_form', 'props' => ['form' => ['key' => 'e2eembed'] + $form, 'mode' => 'embed']]);
echo json_encode($out, JSON_UNESCAPED_SLASHES);
