<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Gf;

/**
 * The few Gravity Forms calls the adapter needs, so GfAdapter stays testable without WordPress.
 * Forms and fields come back as plain arrays (GF_Field objects JSON-normalised).
 */
interface GfSource
{
    public function active(): bool;

    /**
     * Active, not trashed forms.
     *
     * @return list<array{id: string, title: string}>
     */
    public function forms(): array;

    /**
     * The form as GFAPI::get_form() returns it, normalised to arrays; null when it does not exist
     * or is inactive/trashed.
     *
     * @return array{title: string, fields: list<array<string, mixed>>}|null
     */
    public function form(string $formId): ?array;

    /** GF's rendered form markup (what the shortcode prints), or null when the form does not exist. */
    public function html(string $formId): ?string;

    /** The consent field's revision id GF's own markup posts (GFFormsModel::get_latest_form_revisions_id). */
    public function revisionId(string $formId): string;

    /**
     * Runs GFAPI::submit_form() — the full pipeline (validation, spam filters, entry,
     * notifications, feeds). Initiated "by API", which only skips GF's JavaScript-dependent
     * checks (version_hash, speed check, source URL); our route has already run its own.
     *
     * @param array<string, string|list<string>> $inputs GF input names (input_1_3) => value
     * @param array<string, array<string, mixed>> $files `$_FILES` entries keyed by GF input name
     * @return array<string, mixed>|null GF's result array, ['error' => message] for a WP_Error,
     *                                   or null when the form does not exist
     */
    public function submit(string $formId, array $inputs, array $files = []): ?array;

    /** GF's own summary for a failed validation, in the site's language. */
    public function invalidSummary(): string;

    /**
     * Hidden fields to print in the bridge form: a nonce for logged-in visitors (Gravity Forms has
     * none, so a third-party page could otherwise submit a form as the signed-in user).
     *
     * @return array<string, string>
     */
    public function hiddenFields(string $formId): array;

    /** Whether the posted nonce is valid; always true for guests (nothing to forge for them). */
    public function verifyToken(string $formId, string $token): bool;
}
