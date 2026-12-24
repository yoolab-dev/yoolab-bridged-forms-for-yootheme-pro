<?php

declare(strict_types=1);

namespace Bfforms\Joomla\ConvertForms;

/**
 * Convert Forms as ConvertFormsFormWriter needs it: the stored form (its `params` JSON), the owner
 * recorded by this plugin, writes through Convert Forms' own form model, and the current user's
 * permissions. One live implementation (JoomlaConvertFormsFormGateway); tests use a fake.
 */
interface ConvertFormsFormGateway
{
    /** Convert Forms is installed and enabled. */
    public function active(): bool;

    /**
     * The form, whatever the current user may see (the front end reads it for visitors); null when
     * it does not exist or is trashed.
     *
     * @return array{id: int, title: string, params: array<string, mixed>, owner: string}|null
     */
    public function get(int $formId): ?array;

    /** @return list<array{id: string, title: string}> forms the current user may edit, by title */
    public function all(): array;

    /**
     * Creates ($formId 0) or updates a form as Convert Forms' editor does, and returns its id.
     * Throws with Convert Forms' own message when it refuses the form.
     *
     * @param array<string, mixed> $params the whole `params` array (fields, settings…)
     */
    public function save(int $formId, string $title, array $params): int;

    /** Records $owner (a canvas' form key) as the layout allowed to write the form. */
    public function claim(int $formId, string $owner): void;

    /**
     * Settings Convert Forms gives a new form in its editor.
     *
     * @return array<string, mixed>
     */
    public function formDefaults(): array;

    /**
     * Options Convert Forms gives a new field of one type in its editor.
     *
     * @return array<string, mixed>
     */
    public function fieldDefaults(string $type): array;

    /** The current user may create Convert Forms forms. */
    public function canCreate(): bool;

    /** The current user may edit Convert Forms forms. */
    public function canEdit(): bool;

    /** Administrator URL of a Convert Forms view. */
    public function adminUrl(string $query): string;
}
