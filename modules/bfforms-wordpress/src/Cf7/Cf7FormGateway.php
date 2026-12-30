<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Cf7;

/**
 * Contact Form 7 as Cf7FormWriter needs it: the form template, the owner recorded by this plugin,
 * writes through CF7's own save function, and the current user's CF7 permissions. One live
 * implementation (WpCf7FormGateway); tests use a fake.
 *
 * `mail` is CF7's Mail as stored, `mail_text` every text CF7 sends in one (Mail, and Mail (2) when active), `mark`
 * the fingerprint (Cf7Mail::mark) of what this plugin wrote into the mail last, '' when it does not follow the fields.
 *
 * @phpstan-type StoredForm array{id: int, title: string, form: string, owner: string, mail: array<string, mixed>, mail_text: string, mark: string}
 */
interface Cf7FormGateway
{
    /** Installed CF7 version, or null when Contact Form 7 is not active. */
    public function version(): ?string;

    /** @return StoredForm|null */
    public function get(int $formId): ?array;

    /** @return list<array{id: string, title: string}> forms, by title */
    public function all(): array;

    /** @return list<string> names WordPress reads from any request (`name`, `day`), so a field must not have them */
    public function reservedNames(): array;

    /** @return array<string, mixed> the mail CF7 gives a new form */
    public function defaultMail(): array;

    /**
     * Creates a form with this mail, marked as ours, and CF7's default messages and settings.
     *
     * @param array<string, mixed> $mail
     */
    public function create(string $title, string $form, string $owner, array $mail): int;

    /**
     * Replaces the form template; messages and settings stay as they are.
     *
     * @param array<string, mixed>|null $mail new mail, marked as ours; null leaves the mail alone, for good: its
     *        mark is removed
     */
    public function update(int $formId, string $form, ?array $mail = null): void;

    /** Records $owner (a canvas' form key) as the layout allowed to write the form. */
    public function claim(int $formId, string $owner): void;

    /** Flamingo (stores CF7 submissions) is active. */
    public function flamingo(): bool;

    /** The current user may create CF7 forms. */
    public function canCreate(): bool;

    /** The current user may edit this CF7 form. */
    public function canEdit(int $formId): bool;
}
