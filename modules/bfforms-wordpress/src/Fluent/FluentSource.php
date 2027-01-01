<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Fluent;

/**
 * The few Fluent Forms calls the adapter needs, so FluentAdapter stays testable without WordPress. Fields come back as
 * Fluent Forms stores them (decoded `form_fields`, containers included).
 */
interface FluentSource
{
    /** Older versions have known holes in the submission itself (CVE-2026-150564, CVE-2026-150565). */
    public const MIN_VERSION = '7.0.0';

    /** Installed version, or null when Fluent Forms is not active. */
    public function version(): ?string;

    /** @return list<array{id: string, title: string}> published forms */
    public function forms(): array;

    /**
     * The form, or null when it does not exist or is not published.
     *
     * @return array{title: string, fields: list<array<string, mixed>>, payment: bool, conversational: bool}|null
     */
    public function form(string $formId): ?array;

    /** Fluent Forms' rendered form markup, or null when the form does not exist. */
    public function html(string $formId): ?string;

    /** Public site key of the Turnstile that Fluent Forms will check on this form; null when it checks none. */
    public function turnstile(string $formId): ?string;

    /** @return array<string, string> hidden inputs for the bridge's form (the nonce, on sites that switched it on) */
    public function hiddenFields(string $formId): array;

    /**
     * Runs Fluent Forms' own submission pipeline, or null when the form does not exist.
     *
     * @param array<string, mixed> $data field name => value, as its own form posts them (not slashed)
     * @param array<string, string> $tokens captcha answers and nonce, keyed as the bridge posts them
     * @param string $clientIp the visitor's address, where it is not the one of the connection
     * @return array{errors: array<mixed>, limited: bool, message: string, spam: bool}|null errors by field name or form-level key
     */
    public function submit(string $formId, array $data, array $tokens, string $clientIp): ?array;
}
