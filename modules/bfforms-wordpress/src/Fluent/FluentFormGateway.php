<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Fluent;

/**
 * Fluent Forms as FluentFormWriter needs it: the stored form (its `form_fields` array), the owner recorded by this
 * plugin, writes through Fluent Forms' own services, and the current user's Fluent Forms permissions. One live
 * implementation (WpFluentFormGateway); tests use a fake.
 */
interface FluentFormGateway
{
    /** Installed version, or null when Fluent Forms is not active. */
    public function version(): ?string;

    /**
     * The form, whatever the current user may see (the front end reads it for visitors).
     *
     * @return array{id: int, title: string, data: array<string, mixed>, owner: string, problem: string}|null
     *         problem: why the bridge cannot send this form, for the editor ('' = it can)
     */
    public function get(int $formId): ?array;

    /** @return list<array{id: string, title: string}> forms the current user may edit, by title */
    public function all(): array;

    /**
     * Fluent Forms' own definition of a new element, in the site's language.
     *
     * @return array<string, mixed>
     */
    public function element(string $element): array;

    /** Creates an empty form with Fluent Forms' defaults (its admin mail is off) and records $owner. */
    public function create(string $owner): int;

    /**
     * Saves title and fields as Fluent Forms' editor does.
     *
     * @param array<string, mixed> $data `form_fields`
     */
    public function update(int $formId, string $title, array $data): void;

    /** Records $owner (a canvas' form key) as the layout allowed to write the form. */
    public function claim(int $formId, string $owner): void;

    /** The form sends at least one mail. */
    public function mails(int $formId): bool;

    /** The current user may create Fluent Forms forms. */
    public function canCreate(): bool;

    /** The current user may edit this Fluent Forms form. */
    public function canEdit(int $formId): bool;
}
