<?php

declare(strict_types=1);

namespace Bfforms\Builder;

/**
 * Shared form definitions (spec §7.1): each form is stored once, as its own builder layout whose
 * root holds a Form canvas, and pages place it by id. One implementation per CMS.
 */
interface DefinitionStore
{
    /** @return list<array{id: string, title: string}> newest first */
    public function all(): array;

    /** Builder JSON of a definition, or null when it does not exist (or is trashed). */
    public function layout(string $id): ?string;

    /** Customizer URL that opens the definition in the builder, or null when it does not exist. */
    public function editUrl(string $id, string $return = ''): ?string;
}
