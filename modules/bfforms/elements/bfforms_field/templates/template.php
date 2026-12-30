<?php

defined('ABSPATH') || defined('_JEXEC') || exit();

/**
 * Renders one bound field with UIkit form classes. Every value that reaches the page goes
 * through $this->e() or HtmlElement::attrs (both htmlspecialchars).
 *
 * @var array<string, mixed> $props    field props (binding field_* + layout)
 * @var array<string, mixed> $element  parent bfforms_form props
 * @var \YOOtheme\View $this
 */

$type = (string) ($props['field_type'] ?? '');
$id = (string) ($props['field_id'] ?? '');

// Unsupported fields are listed in the builder but never rendered: the form would submit
// without them and the plugin would reject or silently drop the entry.
if ($id === '' || $type === '' || $type === 'unsupported') {
    return;
}

$key = (string) (((array) $element['form'])['key'] ?? 'form');
$domId = 'bf-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $key . '-' . $id);
$name = "f[{$id}]";
$label = (string) ($props['label'] !== '' && $props['label'] !== null ? $props['label'] : ($props['field_label'] ?? ''));
$required = !empty($props['field_required']);
$multiple = !empty($props['field_multiple']);
// Layout JSON is decoded without `assoc`, so each choice arrives as stdClass.
$choices = array_values(array_filter(array_map(
    static fn($c) => is_object($c) ? get_object_vars($c) : $c,
    (array) ($props['field_choices'] ?? []),
), 'is_array'));
$default = (string) ($props['field_default'] ?? '');
$hiddenLabel = $element['label_layout'] === 'hidden';
$horizontal = $element['label_layout'] === 'horizontal';
$star = $required && $element['show_required'] ? ' <span class="uk-text-danger" aria-hidden="true">*</span>' : '';

if ($type === 'hidden') {
    echo $this->el('input', ['type' => 'hidden', 'name' => $name, 'value' => $default])->render([]);

    return;
}

// Select props reach class attributes: only the values the settings offer.
$size = in_array($element['form_size'] ?? '', ['small', 'large'], true) ? " uk-form-{$element['form_size']}" : '';
$style = ($element['form_style'] ?? '') === 'blank' ? ' uk-form-blank' : '';

$cell = $this->el('div', [
    'class' => [
        'el-item',
        'uk-width-{width}@{width_breakpoint} {@width_breakpoint}',
        'uk-width-{width} {@!width_breakpoint}',
    ],
]);

// Every control points at its error container, filled by bfforms.js from the plugin's messages.
$describedBy = trim(($props['help'] ? "{$domId}-help " : '') . "{$domId}-error");
$common = [
    'id' => $domId,
    'required' => $required,
    'aria-describedby' => $describedBy,
];
$error = '<div id="' . $this->e($domId) . '-error" class="uk-text-danger uk-text-small uk-margin-small-top" data-bfforms-error="' . $this->e($id) . '" hidden></div>';

$labelClass = 'uk-form-label' . ($hiddenLabel ? ' uk-hidden-visually' : '');
$isGroup = in_array($type, ['radio', 'checkbox'], true);

?>

<?= $cell($props) ?>

<?php if ($type === 'consent') : ?>

    <label class="uk-form-label"><?= $this->el('input', ['class' => 'el-input uk-checkbox', 'type' => 'checkbox', 'name' => $name, 'value' => '1'] + $common)->render([]) ?> <?= $this->e($label) ?><?= $star ?></label>
    <?= $error ?>

<?php else : ?>

    <?php if ($isGroup) : ?>
    <fieldset class="uk-fieldset" aria-describedby="<?= $this->e($describedBy) ?>">
        <legend class="<?= $labelClass ?>"><?= $this->e($label) ?><?= $star ?></legend>
    <?php else : ?>
        <label class="<?= $labelClass ?>" for="<?= $this->e($domId) ?>"><?= $this->e($label) ?><?= $star ?></label>
    <?php endif ?>

    <?php if ($horizontal) : ?><div class="uk-form-controls<?= $isGroup ? ' uk-form-controls-text' : '' ?>"><?php endif ?>

    <?php if ($type === 'textarea') : ?>

        <?= $this->el('textarea', ['class' => "el-input uk-textarea{$size}{$style}", 'name' => $name, 'rows' => '5',
            'placeholder' => $props['field_placeholder'] ?? '',
            'minlength' => $props['field_minlength'] ?? null, 'maxlength' => $props['field_maxlength'] ?? null] + $common)
            ->render([], [], $this->e($default)) ?>

    <?php elseif ($type === 'select') : ?>

        <select <?= \YOOtheme\View\HtmlElement::attrs(['class' => "el-input uk-select{$size}{$style}", 'name' => $multiple ? "{$name}[]" : $name, 'multiple' => $multiple] + $common) ?>>
            <?php if (!$multiple && ($props['field_placeholder'] ?? '') !== '') : ?>
            <option value=""><?= $this->e($props['field_placeholder']) ?></option>
            <?php endif ?>
            <?php foreach ($choices as $choice) : ?>
            <option value="<?= $this->e($choice['value'] ?? '') ?>"<?= !empty($choice['selected']) ? ' selected' : '' ?>><?= $this->e($choice['label'] ?? '') ?></option>
            <?php endforeach ?>
        </select>

    <?php elseif ($type === 'file') : ?>

        <?php
        // UIkit's custom file control: the native input stays the real control (keyboard,
        // screen readers), the text input only shows the chosen name. Types and size come from
        // the plugin's own rules; the plugin checks them again on submit.
        $accept = implode(',', array_filter(array_map('strval', (array) ($props['field_accept'] ?? []))));
        $maxBytes = (int) ($props['field_maxbytes'] ?? 0);
        $maxFiles = $multiple ? (int) ($props['field_maxfiles'] ?? 0) : 0;
        ?>
        <div class="uk-width-1-1" uk-form-custom="target: true">
            <?= $this->el('input', array_filter(['type' => 'file', 'name' => $multiple ? "{$name}[]" : $name,
                'multiple' => $multiple, 'accept' => $accept !== '' ? $accept : null,
                'data-bfforms-max-bytes' => $maxBytes > 0 ? (string) $maxBytes : null,
                'data-bfforms-max-files' => $maxFiles > 0 ? (string) $maxFiles : null,
            ], static fn($v) => $v !== null && $v !== false) + $common)->render([]) ?>
            <input class="el-input uk-input<?= $size ?><?= $style ?>" type="text" tabindex="-1" aria-hidden="true" placeholder="<?= $this->e(($props['field_placeholder'] ?? '') !== '' ? $props['field_placeholder'] : \Bfforms\I18n::t('Choose a file')) ?>" readonly>
        </div>

    <?php elseif ($isGroup) : ?>

        <?php foreach ($choices as $i => $choice) : ?>
        <label class="uk-margin-small-right"><?= $this->el('input', array_filter([
            'class' => $type === 'radio' ? 'el-input uk-radio' : 'el-input uk-checkbox',
            'type' => $type,
            'name' => $type === 'checkbox' && $multiple ? "{$name}[]" : $name,
            'value' => (string) ($choice['value'] ?? ''),
            'checked' => !empty($choice['selected']),
            // Native validation only knows "one of the radios"; checkbox groups are checked server-side.
            'required' => $type === 'radio' && $required && $i === 0,
        ], static fn($v) => $v !== false && $v !== null))->render([]) ?> <?= $this->e($choice['label'] ?? '') ?></label>
        <?php endforeach ?>

    <?php else : ?>

        <?= $this->el('input', array_filter(['class' => "el-input uk-input{$size}{$style}", 'type' => $type, 'name' => $name,
            'value' => $default,
            'placeholder' => ($props['field_placeholder'] ?? '') !== '' ? $props['field_placeholder'] : ($hiddenLabel ? $label : null),
            'minlength' => $props['field_minlength'] ?? null, 'maxlength' => $props['field_maxlength'] ?? null,
            'min' => $props['field_min'] ?? null, 'max' => $props['field_max'] ?? null,
            'autocomplete' => match ($type) {
                'email' => 'email', 'tel' => 'tel', 'url' => 'url', default => null,
            },
        ], static fn($v) => $v !== null && $v !== '') + $common)->render([]) ?>

    <?php endif ?>

    <?php if ($props['help']) : ?>
        <div id="<?= $this->e($domId) ?>-help" class="uk-text-meta uk-margin-small-top"><?= $this->e($props['help']) ?></div>
    <?php endif ?>

    <?= $error ?>

    <?php if ($horizontal) : ?></div><?php endif ?>

    <?php if ($isGroup) : ?></fieldset><?php endif ?>

<?php endif ?>

<?= $cell->end() ?>
