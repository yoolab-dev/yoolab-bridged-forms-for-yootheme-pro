<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Wpforms;

/**
 * The few WPForms calls the adapter needs, so WpformsAdapter stays testable without WordPress.
 * Form data comes back as WPForms stores it (decoded post_content).
 */
interface WpformsSource
{
    public function active(): bool;

    /**
     * Published forms.
     *
     * @return list<array{id: string, title: string}>
     */
    public function forms(): array;

    /**
     * The form data, or null when the form does not exist or is not published.
     *
     * @return array{title: string, fields: list<array<string, mixed>>, settings: array<string, mixed>}|null
     */
    public function form(string $formId): ?array;

    /** WPForms' rendered form markup, or null when the form does not exist. */
    public function html(string $formId): ?string;

    /**
     * Site-wide captcha settings, when a provider is configured.
     *
     * @return array{provider: string, siteKey: string}|null
     */
    public function captcha(): ?array;

    /**
     * The class WPForms puts on its confirmation, which depends on its "Include Form Styling"
     * setting (Frontend::confirmation): `wpforms-confirmation-container-full` or
     * `wpforms-confirmation-container`.
     */
    public function confirmationClass(): string;

    /**
     * Hidden fields to print in the bridge form (the nonce WPForms checks for logged-in users).
     *
     * @return array<string, string>
     */
    public function hiddenFields(string $formId): array;

    /** What WPForms says above a form with refused fields, in its own translation. */
    public function invalidSummary(): string;

    /**
     * Runs WPForms_Process::process() — validation, spam filters, entry, notifications.
     * Only WPForms' JavaScript-dependent checks are switched off, and only for this call.
     *
     * @param array<string, mixed> $fields wpforms[fields] as WPForms' own markup posts it
     * @param array<string, string> $tokens nonce / captcha token, passed where WPForms reads them
     * @param array<string, array<string, mixed>> $files classic upload fields: `$_FILES` entries keyed wpforms_<form>_<field>
     * @param array<string, list<array{name: string, type: string, tmp_name: string, error: int, size: int}>> $modern
     *        "modern" upload fields, keyed wpforms_<form>_<field>: staged in WPForms' tmp folder the way
     *        its own asynchronous uploader leaves them, then listed in that `$_POST` key
     * @return array{errors: array<int|string, mixed>, entryId: int, confirmation: string, spam: bool}|null
     *         null when the form does not exist; spam: stored as a spam entry (WPForms' "Store spam
     *         entries"), which it confirms to the visitor like any other
     */
    public function submit(string $formId, array $fields, array $tokens, array $files = [], array $modern = []): ?array;
}
