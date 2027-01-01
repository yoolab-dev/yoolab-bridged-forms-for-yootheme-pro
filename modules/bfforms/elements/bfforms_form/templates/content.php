<?php

defined('ABSPATH') || defined('_JEXEC') || exit();

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var list<object> $children
 * @var \YOOtheme\Builder $builder
 * @var \YOOtheme\View $this
 * @var string $embed  plugin markup, set by the element transform in embed mode
 * @var ?\Bfforms\Embed\EmbedHints $hints set when embed mode is styled with UIkit
 * @var array{token: string, stamp: string, hidden: array<string, string>, captcha: ?\Bfforms\Submit\Captcha} $bridge
 * @var string $action submit route URL
 * @var array{definition: ?string, title: string, url: ?string} $convert customizer only, Gravity Forms forms
 */

use Bfforms\I18n;
use Bfforms\Submit\Returned;

$el = $this->el('div');

$form = (array) $props['form'];

$grid = $this->el('div', [
    'class' => [
        'uk-grid-{gap} {@!row_gap}',
        'uk-grid-column-{gap} {@row_gap}',
        'uk-grid-row-{row_gap}',
    ],
    'uk-grid' => true,
]);

$button = $this->el('button', [
    'class' => [
        'el-button',
        'uk-button uk-button-{button_style}',
        'uk-button-{form_size} {@!button_style: text}',
        'uk-width-1-1 {@button_fullwidth}',
    ],
    'type' => 'submit',
]);

?>

<?= $el($props, $attrs) ?>

<?php if (!empty($convert)) : ?>
<div class="uk-alert uk-alert-primary">
    <?php if ($convert['definition'] !== null) : ?>
    <?php // %element% is the one placeholder with markup: it goes in after the translation is escaped.?>
    <?= strtr($this->e(I18n::admin('This form is now designed in the builder as "%title%". Replace this element with a %element% element, choose "%title%", then save the page.')), [
        '%title%' => $this->e($convert['title']), '%element%' => '<strong>Saved form</strong>',
    ]) ?>
    <?php if ($convert['url'] !== null) : ?><a href="<?= $this->e($convert['url']) ?>" target="_top"><?= $this->e(I18n::admin('Edit form')) ?></a><?php endif ?>
    <?php else : ?>
    <?= $this->e(I18n::admin('Design this Gravity Forms form in the builder: its fields become elements you can lay out freely, and changes stay in sync with Gravity Forms.')) ?>
    <?php if ($convert['url'] !== null) : ?><a class="uk-button uk-button-default uk-button-small" href="<?= $this->e($convert['url']) ?>" target="_top"><?= $this->e(I18n::admin('Convert')) ?></a><?php endif ?>
    <?php endif ?>
</div>
<?php endif ?>

<?php if ($props['mode'] === 'embed') : ?>

    <?php if (!empty($hints)) : ?>
    <div data-bfforms-embed="<?= $this->e(json_encode($hints->toArray(), JSON_UNESCAPED_SLASHES)) ?>" data-bfforms-key="<?= $this->e((string) ($form['key'] ?? '')) ?>">
        <?= $embed ?>
        <div class="el-status uk-margin-top" aria-hidden="true" hidden></div>
    </div>
    <?php else : ?>
    <?= $embed ?? '' ?>
    <?php endif ?>

<?php else : ?>

    <?php
    $key = (string) ($form['key'] ?? '');
    $captcha = $bridge['captcha'];
    $texts = I18n::script();
    // Outcome of a submission made without JavaScript (303 back with ?bf_status=).
    $returned = Returned::to($key, $_GET, (string) $props['message_success']);
    // A file field needs a multipart body (bfforms.js always sends FormData; this is for no-JS).
    $hasFile = false;
    foreach ($children as $child) {
        $childProps = (array) ($child->props ?? []);
        $hasFile = $hasFile || (($childProps['field_type'] ?? '') === 'file');
    }
    ?>

    <form id="bf-<?= $this->e($key) ?>"<?= $hasFile ? ' enctype="multipart/form-data"' : '' ?> class="uk-form <?= $props['label_layout'] === 'horizontal' ? 'uk-form-horizontal' : 'uk-form-stacked' ?>" method="post" action="<?= $this->e($action) ?>" data-bfforms="v1" data-bfforms-key="<?= $this->e($key) ?>" data-bfforms-success="<?= $this->e($props['message_success']) ?>"<?= $texts !== '' ? ' data-bfforms-texts="' . $this->e($texts) . '"' : '' ?>>

        <?= $grid($props) ?>
            <?php foreach ($children as $child) : ?>
            <?= $builder->render($child, ['element' => $props]) ?>
            <?php endforeach ?>
        <?= $grid->end() ?>

        <?php // Honeypot: hidden from people and assistive tech, bots tend to fill it.?>
        <div class="uk-hidden" aria-hidden="true">
            <label><?= $this->e(I18n::t('Leave this field empty')) ?> <input type="text" name="_bf_hp" value="" tabindex="-1" autocomplete="off"></label>
        </div>
        <input type="hidden" name="_bf_form" value="<?= $this->e($bridge['token']) ?>">
        <input type="hidden" name="_bf_t" value="<?= $this->e($bridge['stamp']) ?>">
        <input type="hidden" name="_bf_key" value="<?= $this->e($key) ?>">
        <input type="hidden" name="_bf_lang" value="<?= $this->e(I18n::locale()) ?>">
        <?php foreach ($bridge['hidden'] as $name => $value) : ?>
        <input type="hidden" name="<?= $this->e($name) ?>" value="<?= $this->e($value) ?>">
        <?php endforeach ?>

        <?php if ($captcha) : ?>
        <?php // The plugin's own widget and site key; the token posts under the key the plugin reads.?>
        <div class="uk-margin-top cf-turnstile" data-sitekey="<?= $this->e($captcha->siteKey) ?>" data-response-field-name="<?= $this->e($captcha->responseField) ?>" data-bfforms-captcha="<?= $this->e($captcha->type) ?>"></div>
        <?php endif ?>

        <div class="uk-margin-top">
            <?= $button($props, [], $this->e(($props['label_button'] ?? '') ?: I18n::t('Send'))) ?>
        </div>

        <div class="el-status uk-margin-top" role="status" aria-live="polite"<?= $returned === null ? ' hidden' : '' ?>>
            <?php if ($returned !== null) : ?>
            <div class="uk-alert <?= $returned->sent ? 'uk-alert-success' : 'uk-alert-danger' ?>"><?= $this->e($returned->message) /* escaped by e(). nosemgrep: php.lang.security.injection.echoed-request.echoed-request */ ?></div>
            <?php endif ?>
        </div>

    </form>

<?php endif ?>

<?= $el->end() ?>
