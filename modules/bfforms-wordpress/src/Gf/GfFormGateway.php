<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Gf;

/**
 * Gravity Forms as GfFormWriter needs it: forms as plain arrays, writes, and the current user's GF
 * permissions. One live implementation (WpGfFormGateway, GFAPI); tests use a fake.
 */
interface GfFormGateway
{
    /** Installed GF version, or null when Gravity Forms is not active. */
    public function version(): ?string;

    /** @return array<string, mixed>|null the form with plain-array fields */
    public function get(int $formId): ?array;

    /** @return list<array{id: string, title: string}> active forms, by title */
    public function all(): array;

    /** @param array<string, mixed> $form */
    public function add(array $form): int;

    /** @param array<string, mixed> $form */
    public function update(array $form, int $formId): void;

    /** The current user may create GF forms. */
    public function canCreate(): bool;

    /** The current user may edit GF forms. */
    public function canEdit(): bool;
}
