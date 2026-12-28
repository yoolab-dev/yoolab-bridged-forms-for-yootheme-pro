<?php

declare(strict_types=1);

namespace Bfforms\Schema;

/**
 * One field of a plugin form, normalised so the builder and the renderer never see
 * plugin-specific shapes. Adapters build these; nothing else does.
 */
final class Field
{
    /** Field types the bridge renders itself (spec §7.3). Anything else is UNSUPPORTED. */
    public const TYPES = [
        'text', 'email', 'tel', 'url', 'number', 'date', 'textarea',
        'select', 'radio', 'checkbox', 'consent', 'hidden', 'file',
    ];

    /** A field the bridge cannot render; its form needs embed mode. */
    public const UNSUPPORTED = 'unsupported';

    /**
     * @param string $id Plugin field id as the adapter submits it (CF7 tag name, GF "2.3").
     * @param list<Choice> $choices
     * @param list<string> $accept file fields: HTML `accept` tokens (".pdf", "image/*"); [] = any
     * @param ?int $maxBytes file fields: the plugin's size limit per file, when it has one
     * @param ?int $maxFiles multiple file fields: the plugin's limit on the number of files
     * @param bool $inverted consent fields: ticking it means refusing (CF7's `invert` option)
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly string $label = '',
        public readonly bool $required = false,
        public readonly array $choices = [],
        public readonly bool $multiple = false,
        public readonly string $placeholder = '',
        public readonly string $default = '',
        public readonly ?int $minLength = null,
        public readonly ?int $maxLength = null,
        public readonly ?string $min = null,
        public readonly ?string $max = null,
        public readonly string $unsupportedReason = '',
        public readonly array $accept = [],
        public readonly ?int $maxBytes = null,
        public readonly ?int $maxFiles = null,
        public readonly bool $inverted = false,
    ) {
        if ($id === '') {
            throw new \InvalidArgumentException('Field id must not be empty.');
        }
        if ($type !== self::UNSUPPORTED && !in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown field type "%s" for field "%s".', $type, $id));
        }
    }

    public function isSupported(): bool
    {
        return $this->type !== self::UNSUPPORTED;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'label' => $this->label,
            'required' => $this->required,
            'choices' => array_map(static fn(Choice $c): array => $c->toArray(), $this->choices),
            'multiple' => $this->multiple,
            'placeholder' => $this->placeholder,
            'default' => $this->default,
            'minLength' => $this->minLength,
            'maxLength' => $this->maxLength,
            'min' => $this->min,
            'max' => $this->max,
            'unsupportedReason' => $this->unsupportedReason,
            'accept' => $this->accept,
            'maxBytes' => $this->maxBytes,
            'maxFiles' => $this->maxFiles,
            'inverted' => $this->inverted,
        ];
    }
}
