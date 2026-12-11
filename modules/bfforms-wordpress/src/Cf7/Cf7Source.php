<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Cf7;

/**
 * Narrow view of Contact Form 7 the adapter depends on. Production code reads CF7
 * (WpCf7Source); tests feed plain objects, so the mapping is tested without WordPress.
 */
interface Cf7Source
{
    public function active(): bool;

    /**
     * @return list<array{id: string, title: string}>
     */
    public function forms(): array;

    /** Form title, or null when the form does not exist. */
    public function title(string $formId): ?string;

    /**
     * The form's tags in order, as returned by WPCF7_ContactForm::scan_form_tags(). Only the
     * public properties type, basetype, name, options, values, labels and content are read.
     *
     * @return list<object>|null null when the form does not exist
     */
    public function tags(string $formId): ?array;

    /** CF7's rendered form markup (what the shortcode prints), or null when the form does not exist. */
    public function html(string $formId): ?string;

    /**
     * Hidden inputs CF7 itself would print that its checks depend on: the `_wpnonce` for
     * logged-in users when nonce verification is active.
     *
     * @return array<string, string>
     */
    public function hiddenFields(string $formId): array;

    /** Public Turnstile site key configured in CF7, or null when Turnstile is not set up. */
    public function turnstileSiteKey(): ?string;

    /**
     * Runs WPCF7_ContactForm::submit() with $post as the request body.
     *
     * @param array<string, string|list<string>> $post
     * @param array<string, array<string, mixed>> $files `$_FILES` entries keyed by tag name
     * @return array<string, mixed>|null CF7's result array, or null when the form does not exist
     */
    public function submit(string $formId, array $post, array $files = []): ?array;

    /** Site-wide CF7 captcha integration: none, turnstile or recaptcha. */
    public function captcha(): string;
}
