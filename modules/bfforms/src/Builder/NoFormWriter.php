<?php

declare(strict_types=1);

namespace Bfforms\Builder;

/** No supported form plugin on this CMS: builder-first forms are not synced. */
final class NoFormWriter implements FormWriter
{
    public function provider(): string
    {
        return '';
    }

    public function label(): string
    {
        return '';
    }

    public function postsChoiceText(): bool
    {
        return false;
    }

    public function active(): bool
    {
        return false;
    }

    public function sync(string $formId, string $title, array $fields, string $owner): array
    {
        throw new \RuntimeException('bfforms: no form plugin can store builder-first forms on this site');
    }

    public function claim(string $formId, string $owner): void
    {
        throw new \RuntimeException('bfforms: no form plugin can store builder-first forms on this site');
    }

    public function read(string $formId, string $fieldId, string $kind = ''): ?array
    {
        return null;
    }

    public function forms(): array
    {
        return [];
    }

    public function describe(string $formId): ?array
    {
        return null;
    }

    public function logic(string $formId, string $fieldId): ?array
    {
        return null;
    }

    public function editUrl(string $formId): string
    {
        return '';
    }

    public function nameInputs(string $fieldId): array
    {
        return [$fieldId . '.3', $fieldId . '.6'];
    }

    public function inputName(string $formId, string $fieldId): string
    {
        return $fieldId;
    }

    public function pages(): bool
    {
        return true;
    }

    public function kinds(): array
    {
        return array_values(Canvas::KINDS);
    }

    public function entriesUrl(string $formId): string
    {
        return '';
    }
}
