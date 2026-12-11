<?php

declare(strict_types=1);

namespace Bfforms\Adapter;

/** A plugin form as listed in the builder's form picker. */
final class FormRef
{
    public function __construct(
        public readonly string $id,
        public readonly string $title,
    ) {}

    /**
     * @return array{id: string, title: string}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'title' => $this->title];
    }
}
