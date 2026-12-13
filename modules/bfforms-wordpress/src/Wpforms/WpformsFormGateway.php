<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Wpforms;

/**
 * WPForms as WpformsFormWriter needs it: the form data (WPForms' `post_content` array), the owner
 * recorded by this plugin, writes through WPForms' own form handler, and the current user's
 * WPForms permissions. One live implementation (WpWpformsFormGateway); tests use a fake.
 */
interface WpformsFormGateway
{
    /** Installed WPForms version, or null when WPForms is not active. */
    public function version(): ?string;

    /** WPForms Pro (its field types: phone, website, date, file, hidden, page break). */
    public function pro(): bool;

    /**
     * The form, whatever the current user may see (the front end reads it for visitors).
     *
     * @return array{id: int, title: string, data: array<string, mixed>, owner: string}|null
     */
    public function get(int $formId): ?array;

    /** @return list<array{id: string, title: string}> forms the current user may edit, by title */
    public function all(): array;

    /** Creates an empty form with WPForms' default notification and confirmation; records $owner. */
    public function create(string $title, string $owner): int;

    /**
     * Saves the whole form data (fields, settings…) as WPForms' builder does.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $formId, array $data): void;

    /** Records $owner (a canvas' form key) as the layout allowed to write the form. */
    public function claim(int $formId, string $owner): void;

    /** The current user may create WPForms forms. */
    public function canCreate(): bool;

    /** The current user may edit this WPForms form. */
    public function canEdit(int $formId): bool;
}
