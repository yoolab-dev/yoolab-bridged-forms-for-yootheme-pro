<?php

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
 */

use Bfforms\Builder\Canvas;

$isCustomizer = (bool) \YOOtheme\app(\YOOtheme\Config::class)->get('app.isCustomizer');
$key = (string) ($props['form_key'] ?? '');

Canvas::push($props);
try {
    $content = $builder->render($children);
} finally {
    Canvas::pop();
}

$el = $this->el('div');
$button = static fn(string $style, string $type, string $label, array $extra = []) => sprintf(
    '<button type="%s" class="uk-button uk-button-%s%s"%s>%s</button>',
    $type,
    $style,
    ($props['form_size'] ?? '') && $style !== 'text' ? ' uk-button-' . $props['form_size'] : '',
    implode('', array_map(static fn($k, $v) => ' ' . $k . '="' . htmlspecialchars((string) $v, ENT_QUOTES) . '"', array_keys($extra), $extra)),
    htmlspecialchars($label, ENT_QUOTES),
);

?>
<?= $el($props, $attrs) ?>

<?php if ($isCustomizer) : ?>
    <?php if (!empty($props['sync_error'])) : ?>
    <div class="uk-alert uk-alert-danger">Gravity Forms sync failed: <?= $this->e((string) $props['sync_error']) ?></div>
    <?php elseif (empty($props['form_id'])) : ?>
    <div class="uk-alert uk-alert-primary">Add Form field elements, then save: the Gravity Forms form is created on save.</div>
    <?php else : ?>
    <div class="uk-text-meta uk-margin-small-bottom">Gravity Forms form #<?= $this->e((string) $props['form_id']) ?></div>
    <?php endif ?>
    <?php if (!empty($props['sync_unplaced'])) : ?>
    <div class="uk-alert uk-alert-warning">Fields in Gravity Forms with no element here (kept on the last page): <?= $this->e(implode(', ', (array) $props['sync_unplaced'])) ?></div>
    <?php endif ?>
<?php endif ?>

<?php if ($bridge === null) : ?>
    <?= $content ?>
<?php else : ?>
<form id="bf-<?= $this->e($key) ?>" class="uk-form <?= ($props['label_layout'] ?? '') === 'horizontal' ? 'uk-form-horizontal' : 'uk-form-stacked' ?>" method="post" enctype="multipart/form-data" action="<?= $this->e($action) ?>" data-bfforms="v1" data-bfforms-canvas data-bfforms-key="<?= $this->e($key) ?>" data-bfforms-success="<?= $this->e((string) ($props['message_success'] ?? '')) ?>">

    <div data-bfforms-steps><?= $content ?></div>

    <div class="uk-hidden" aria-hidden="true">
        <label>Leave this field empty <input type="text" name="_bf_hp" value="" tabindex="-1" autocomplete="off"></label>
    </div>
    <input type="hidden" name="_bf_form" value="<?= $this->e($bridge['token']) ?>">
    <input type="hidden" name="_bf_t" value="<?= $this->e($bridge['stamp']) ?>">
    <input type="hidden" name="_bf_key" value="<?= $this->e($key) ?>">
    <?php foreach ($bridge['hidden'] as $name => $value) : ?>
    <input type="hidden" name="<?= $this->e($name) ?>" value="<?= $this->e($value) ?>">
    <?php endforeach ?>

    <div class="uk-margin-top uk-flex uk-flex-between" data-bfforms-nav>
        <?= $button('default', 'button', (string) ($props['label_back'] ?: 'Back'), ['data-bfforms-back' => '', 'hidden' => '']) ?>
        <span class="uk-margin-auto-left">
            <?= $button((string) ($props['button_style'] ?: 'primary'), 'button', (string) ($props['label_next'] ?: 'Next'), ['data-bfforms-next' => '', 'hidden' => '']) ?>
            <?= $button((string) ($props['button_style'] ?: 'primary'), 'submit', (string) ($props['label_button'] ?: 'Send'), ['data-bfforms-submit' => '']) ?>
        </span>
    </div>

    <div class="el-status uk-margin-top" role="status" aria-live="polite" hidden></div>
</form>
<?php endif ?>

<?= $el->end() ?>
