<?php

declare(strict_types=1);

namespace Bfforms\Joomla\ConvertForms;

/**
 * The few Convert Forms calls the adapter needs, so ConvertFormsAdapter stays testable without Joomla.
 * Forms come back as ConvertForms\Form::load() returns them (fields keyed by name).
 */
interface ConvertFormsSource
{
    public function active(): bool;

    /**
     * Published forms.
     *
     * @return list<array{id: string, title: string}>
     */
    public function forms(): array;

    /**
     * The published form, or null.
     *
     * @return array{title: string, fields: list<array<string, mixed>>, params: array<string, mixed>}|null
     */
    public function form(string $formId): ?array;

    /** Convert Forms' rendered form markup (with its assets queued), or null. */
    public function html(string $formId): ?string;

    /**
     * Hidden fields to print in the bridge form: Joomla's form token when Convert Forms has its
     * CSRF check on.
     *
     * @return array<string, string>
     */
    public function hiddenFields(string $formId): array;

    /**
     * Runs Convert Forms' submission model (validation, spam checks, storage, emails, add-ons).
     * Only its JavaScript-bound checks (honeypot v2, time to submit) are satisfied for this call.
     *
     * @param array<string, string|list<string>> $cf cf[...] as Convert Forms' markup posts it
     * @param array<string, string> $tokens the CSRF token, when Convert Forms checks it
     * @return array{ok: true, message: string}|array{ok: false, error: string, thrownBy: string}|null
     *         null when the form does not exist
     */
    public function submit(string $formId, array $cf, array $tokens): ?array;
}
