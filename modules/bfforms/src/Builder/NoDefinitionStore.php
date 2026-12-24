<?php

declare(strict_types=1);

namespace Bfforms\Builder;

/** No shared form definitions on this CMS (yet). */
final class NoDefinitionStore implements DefinitionStore
{
    public function place(): string
    {
        return '';
    }

    public function all(): array
    {
        return [];
    }

    public function layout(string $id): ?string
    {
        return null;
    }

    public function editUrl(string $id, string $return = ''): ?string
    {
        return null;
    }

    public function definitionFor(string $provider, string $formId): ?string
    {
        return null;
    }

    public function importUrl(string $provider, string $formId): ?string
    {
        return null;
    }
}
