<?php

declare(strict_types=1);

namespace Bfforms\Adapter;

use Bfforms\Embed\EmbedHints;
use Bfforms\Schema\FormSchema;
use Bfforms\Submit\RenderExtras;
use Bfforms\Submit\SubmitResult;
use Bfforms\Submit\UploadedFile;

/**
 * The only code allowed to touch a form plugin's internals (spec §6). A plugin update can
 * break its adapter, never the element.
 */
interface AdapterInterface
{
    /** Stable provider id stored in layouts, e.g. "cf7". */
    public function id(): string;

    /** Human name for the builder, e.g. "Contact Form 7". */
    public function title(): string;

    /** Whether the form plugin is installed and active on this site. */
    public function available(): bool;

    /**
     * @return list<FormRef>
     */
    public function listForms(): array;

    /**
     * @throws FormNotFound when the plugin has no such form
     */
    public function getSchema(string $formId): FormSchema;

    /**
     * The plugin's own form markup, for embed mode (spec §5). The plugin handles styling,
     * scripts and submission itself; the bridge only places it in the layout.
     *
     * @throws FormNotFound when the plugin has no such form
     */
    public function embedMarkup(string $formId): string;

    /** Where the plugin's own front-end prints responses and errors, for embed mode styling. */
    public function embedHints(): EmbedHints;

    /**
     * Hidden inputs and captcha widget the plugin needs inside the bridge's form.
     *
     * @throws FormNotFound when the plugin has no such form
     */
    public function renderExtras(string $formId): RenderExtras;

    /**
     * Request keys passed to the plugin verbatim (nonces, captcha responses). Everything
     * else the plugin receives is a field value from the schema.
     *
     * @return list<string>
     */
    public function tokenFields(): array;

    /**
     * Runs the plugin's own submission pipeline: validation, spam checks, notifications,
     * entries, add-ons. Must not weaken any plugin check (spec §9).
     *
     * @param array<string, string|list<string>> $values field id => value, schema fields only
     * @param array<string, string> $tokens subset of tokenFields() present in the request
     * @param array<string, list<UploadedFile>> $files files for the schema's file fields, by id
     * @param string $clientIp the visitor's address, where a trusted proxy or the static exporter names one; for a
     *                         plugin that limits submissions per address
     *
     * @throws FormNotFound when the plugin has no such form
     */
    public function submit(string $formId, array $values, array $tokens, array $files = [], string $clientIp = ''): SubmitResult;
}
