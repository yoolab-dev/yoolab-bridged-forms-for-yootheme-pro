<?php

declare(strict_types=1);

namespace Bfforms\Builder;

/**
 * Shared form definitions (spec §7.1): each form is stored once, as its own builder layout whose
 * root holds a Form canvas, and pages place it by id. One implementation per CMS.
 */
interface DefinitionStore
{
    /** Where the admin lists the forms ("Appearance → Forms"), for messages in the builder. */
    public function place(): string;

    /** @return list<array{id: string, title: string}> newest first */
    public function all(): array;

    /** Builder JSON of a definition, or null when it does not exist (or is trashed). */
    public function layout(string $id): ?string;

    /** Customizer URL that opens the definition in the builder, or null when it does not exist. */
    public function editUrl(string $id, string $return = ''): ?string;

    /** Definition that designs a plugin form, or null (a form belongs to one definition only). */
    public function definitionFor(string $provider, string $formId): ?string;

    /**
     * Signed URL that imports a plugin form as a definition (or reuses the one designing it) and
     * opens it in the builder, coming back to the current page's builder; null when unavailable.
     */
    public function importUrl(string $provider, string $formId): ?string;
}
