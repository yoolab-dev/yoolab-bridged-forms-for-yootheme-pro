<?php

declare(strict_types=1);

namespace Bfforms\Schema;

/** One option of a select, radio or checkbox group. */
final class Choice
{
    public function __construct(
        public readonly string $label,
        public readonly string $value,
        /** Pre-selected when the form loads (the plugin's static default). */
        public readonly bool $selected = false,
    ) {}

    /**
     * @return array{label: string, value: string, selected: bool}
     */
    public function toArray(): array
    {
        return ['label' => $this->label, 'value' => $this->value, 'selected' => $this->selected];
    }
}
