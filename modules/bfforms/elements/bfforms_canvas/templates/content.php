<?php

defined('ABSPATH') || defined('_JEXEC') || exit();

/**
 * Builder-first form (PoC): a <form> around the canvas' own layout. Field elements inside read
 * this form's settings through Canvas::current() (they sit rows and columns deep, where render
 * params do not reach).
 *
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var list<object> $children
 * @var \YOOtheme\Builder $builder
 * @var \YOOtheme\View $this
 * @var array{token: string, stamp: string, hidden: array<string, string>, captcha: ?\Bfforms\Submit\Captcha}|null $bridge
 * @var string $action
 * @var list<array{text: string, link: string, url: string}> $advice customizer only
 * @var string $editUrl the form in the plugin's own editor ('' when none)
 */

use Bfforms\Builder\Canvas;
use Bfforms\I18n;
use Bfforms\Submit\Returned;

$isCustomizer = (bool) \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer');
$key = (string) ($props['form_key'] ?? '');

Canvas::push($props);
try {
    $content = $builder->render($children);
} finally {
    Canvas::pop();
}

$el = $this->el('div');
// Select props reach class attributes: only the values the settings offer (a crafted layout
// cannot break out of the attribute).
$formSize = in_array($props['form_size'] ?? '', ['small', 'large'], true) ? $props['form_size'] : '';
$button = static fn(string $style, string $type, string $label, array $extra = []) => sprintf(
    '<button type="%s" class="uk-button uk-button-%s%s"%s>%s</button>',
    $type,
    in_array($style, ['default', 'primary', 'secondary', 'danger', 'text'], true) ? $style : 'primary',
    $formSize !== '' && $style !== 'text' ? ' uk-button-' . $formSize : '',
    implode('', array_map(static fn($k, $v) => ' ' . $k . '="' . htmlspecialchars((string) $v, ENT_QUOTES) . '"', array_keys($extra), $extra)),
    htmlspecialchars($label, ENT_QUOTES),
);

?>
<?= $el($props, $attrs) ?>

<?php if ($isCustomizer) : ?>
    <?php $plugin = (string) ($pluginName ?? '') ?: 'form plugin'; ?>
    <?php if (!empty($props['sync_error'])) : ?>
    <div class="uk-alert uk-alert-danger"><?= $this->e($plugin) ?> sync failed: <?= $this->e((string) $props['sync_error']) ?></div>
    <?php elseif (empty($props['form_id'])) : ?>
    <div class="uk-alert uk-alert-primary">Add Form field elements, then save: the <?= $this->e($plugin) ?> form is created on save.</div>
    <?php else : ?>
    <div class="uk-text-meta uk-margin-small-bottom"><?= $this->e($plugin) ?> form #<?= $this->e((string) $props['form_id']) ?></div>
    <?php endif ?>
    <?php
    // Layout JSON is decoded without `assoc`: stored lists arrive as stdClass.
    $rows = static fn($list): array => array_map(static fn($r) => (array) $r, array_values((array) $list));
$unplaced = $rows($props['sync_unplaced'] ?? []);
$overwritten = $rows($props['sync_overwritten'] ?? []);
$notices = array_values(array_filter(array_map(static fn($n) => is_string($n) ? $n : '', (array) ($props['sync_notices'] ?? []))));
$blocking = array_filter($unplaced, static fn(array $u): bool => !empty($u['required']));
?>
    <?php if ($overwritten !== []) : ?>
    <div class="uk-alert uk-alert-warning">
        Changed in both places since the last save; this layout's value was kept:
        <ul class="uk-margin-remove-bottom"><?php foreach ($overwritten as $o) : ?>
            <li><?= $this->e((string) $o['field']) ?> — <?= $this->e(str_replace('field_', '', (string) $o['option'])) ?>: <?= $this->e($plugin) ?> had "<?= $this->e((string) $o['plugin']) ?>", now "<?= $this->e((string) $o['builder']) ?>"</li>
        <?php endforeach ?></ul>
    </div>
    <?php endif ?>
    <?php foreach ($notices as $notice) : ?>
    <div class="uk-alert uk-alert-warning"><?= $this->e($notice) ?></div>
    <?php endforeach ?>
    <?php foreach ($advice ?? [] as $tip) : ?>
    <div class="uk-alert uk-alert-warning"><?= $this->e($tip['text']) ?><?php if ($tip['url'] !== '') : ?> <a href="<?= $this->e($tip['url']) ?>" target="_blank" rel="noopener"><?= $this->e($tip['link']) ?></a><?php endif ?></div>
    <?php endforeach ?>
    <?php if ($unplaced !== []) : ?>
    <div class="uk-alert <?= $blocking !== [] ? 'uk-alert-danger' : 'uk-alert-warning' ?>">
        Fields only in <?= $this->e($plugin) ?> (not in this layout, kept in the plugin form):
        <?= $this->e(implode(', ', array_map(static fn(array $u): string => $u['label'] . (!empty($u['required']) ? ' (required)' : '') . ($u['kind'] === '' ? ' — designed in ' . $plugin . ' only' : ''), $unplaced))) ?>.
        <?php if ($blocking !== []) : ?><strong>A required field that is not in the layout blocks every submission.</strong><?php endif ?>
        Add them with "add the fields that exist only in the form plugin" in this form's settings, or delete them in <?= $this->e($plugin) ?>.
        <?php if (($editUrl ?? '') !== '') : ?><a href="<?= $this->e($editUrl) ?>" target="_blank" rel="noopener">Open in <?= $this->e($plugin) ?></a><?php endif ?>
    </div>
    <?php endif ?>
<?php endif ?>

<?php if ($bridge === null) : ?>
    <?= $content ?>
<?php else : ?>
    <?php $returned = Returned::to($key, $_GET, (string) ($props['message_success'] ?? '')) ?>
    <?php $texts = I18n::script() ?>
<form id="bf-<?= $this->e($key) ?>" class="uk-form <?= ($props['label_layout'] ?? '') === 'horizontal' ? 'uk-form-horizontal' : 'uk-form-stacked' ?>" method="post" enctype="multipart/form-data" action="<?= $this->e($action) ?>" data-bfforms="v1" data-bfforms-canvas data-bfforms-key="<?= $this->e($key) ?>" data-bfforms-success="<?= $this->e((string) ($props['message_success'] ?? '')) ?>"<?= $texts !== '' ? ' data-bfforms-texts="' . $this->e($texts) . '"' : '' ?>>

    <div data-bfforms-steps><?= $content ?></div>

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

    <?php if ($bridge['captcha']) : ?>
    <?php // The plugin's own widget and site key; the token posts under the key the plugin reads.?>
    <div class="uk-margin-top cf-turnstile" data-sitekey="<?= $this->e($bridge['captcha']->siteKey) ?>" data-response-field-name="<?= $this->e($bridge['captcha']->responseField) ?>" data-bfforms-captcha="<?= $this->e($bridge['captcha']->type) ?>"></div>
    <?php endif ?>

    <div class="uk-margin-top uk-flex uk-flex-between" data-bfforms-nav>
        <?= $button('default', 'button', (string) (($props['label_back'] ?? '') ?: I18n::t('Back')), ['data-bfforms-back' => '', 'hidden' => '']) ?>
        <span class="uk-margin-auto-left">
            <?= $button((string) ($props['button_style'] ?: 'primary'), 'button', (string) (($props['label_next'] ?? '') ?: I18n::t('Next')), ['data-bfforms-next' => '', 'hidden' => '']) ?>
            <?= $button((string) ($props['button_style'] ?: 'primary'), 'submit', (string) (($props['label_button'] ?? '') ?: I18n::t('Send')), ['data-bfforms-submit' => '']) ?>
        </span>
    </div>

    <div class="el-status uk-margin-top" role="status" aria-live="polite"<?= $returned === null ? ' hidden' : '' ?>>
        <?php if ($returned !== null) : ?>
        <div class="uk-alert <?= $returned->sent ? 'uk-alert-success' : 'uk-alert-danger' ?>"><?= $this->e($returned->message) /* escaped by e(). nosemgrep: php.lang.security.injection.echoed-request.echoed-request */ ?></div>
        <?php endif ?>
    </div>
</form>
<?php endif ?>

<?= $el->end() ?>
