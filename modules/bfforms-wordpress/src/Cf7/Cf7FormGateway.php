<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Cf7;

/**
 * Contact Form 7 as Cf7FormWriter needs it: the form template, the owner recorded by this plugin,
 * writes through CF7's own save function, and the current user's CF7 permissions. One live
 * implementation (WpCf7FormGateway); tests use a fake.
 */
interface Cf7FormGateway
{
    /** Installed CF7 version, or null when Contact Form 7 is not active. */
    public function version(): ?string;

    /**
     * The form, with `mail` = every mail field CF7 sends, concatenated (subject, body, headers,
     * attachments of Mail, and of Mail (2) when active).
     *
     * @return array{id: int, title: string, form: string, owner: string, mail: string}|null
     */
    public function get(int $formId): ?array;

    /** @return list<array{id: string, title: string}> forms, by title */
    public function all(): array;

    /**
     * Creates a form with CF7's default messages and settings.
     *
     * @param array{subject: string, body: string, additional_headers: string, attachments: string} $mail
     */
    public function create(string $title, string $form, array $mail, string $owner): int;

    /** Replaces the form template; mail, messages and settings stay as they are. */
    public function update(int $formId, string $form): void;

    /** Records $owner (a canvas' form key) as the layout allowed to write the form. */
    public function claim(int $formId, string $owner): void;

    /** Flamingo (stores CF7 submissions) is active. */
    public function flamingo(): bool;

    /** The current user may create CF7 forms. */
    public function canCreate(): bool;

    /** The current user may edit this CF7 form. */
    public function canEdit(int $formId): bool;
}
