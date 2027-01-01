<?php

declare(strict_types=1);

namespace Bfforms\Builder;

/**
 * Writes a builder-first form into its form plugin and reads the plugin's current core values
 * back (PoC). One implementation per plugin, registered by the CMS module.
 */
interface FormWriter
{
    /** Provider id of the adapter that processes the submissions (AdapterRegistry). */
    public function provider(): string;

    /** Name of the form plugin, shown in the builder ("Gravity Forms"). */
    public function label(): string;

    /** The form plugin is installed and active. */
    public function active(): bool;

    /**
     * A choice posts its text, not its value (Contact Form 7: the value after `|` is used in the
     * mail only, and the plugin checks that the posted text is one of the choices).
     */
    public function postsChoiceText(): bool;

    /**
     * Creates the plugin form when $formId is empty, then makes its fields match the layout:
     * new elements become new fields, core props follow Canvas::merge, page breaks become the
     * plugin's pages. Writes the field id, merged core props and snapshot back into each node.
     * Plugin fields with no element are kept (their entries hold data). Throws when the current
     * user lacks the plugin's own permission, or when the form belongs to another layout ($owner
     * is the canvas' form key, recorded in the plugin form on creation or import).
     *
     * @param list<array{node: object{props: array<string, mixed>}&\stdClass, page: int}> $fields
     * @return array{id: string, unplaced: list<array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type: string}>, overwritten: list<array{field: string, option: string, plugin: string, builder: string}>, notices: list<string>}
     *         form id; plugin fields with no element (kind '' = not modelled by the builder); options both sides changed, where the builder won; other warnings for the editor
     */
    public function sync(string $formId, string $title, array $fields, string $owner): array;

    /** Records $owner (a canvas' form key) as the layout allowed to write a plugin form (import). */
    public function claim(string $formId, string $owner): void;

    /**
     * @param string $kind the element's field kind, for a plugin whose one field type serves two
     *                     kinds (Convert Forms: a checkbox is Checkboxes or Consent); '' = unknown
     * @return array<string, mixed>|null the plugin's current core values of one field
     */
    public function read(string $formId, string $fieldId, string $kind = ''): ?array;

    /** @return list<array{id: string, title: string}> the plugin's forms the current user may import (edit) */
    public function forms(): array;

    /**
     * One plugin form as pages of fields (kind '' = not modelled by the builder), for import.
     *
     * @return array{title: string, pages: list<list<array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type: string}>>}|null
     */
    public function describe(string $formId): ?array;

    /**
     * Show/hide rule of one field, for the browser (spec §7.5), or null when it has none or uses
     * something the browser cannot evaluate (the field then stays visible; the plugin decides).
     *
     * @return array{action: 'show'|'hide', match: 'all'|'any', rules: list<array{field: string, op: string, value: string, exact?: bool}>}|null (exact: capital letters count)
     */
    public function logic(string $formId, string $fieldId): ?array;

    /** Admin URL of the form in the plugin's own editor ('' when there is none). */
    public function editUrl(string $formId): string;

    /**
     * Input names of a Name field's first and last parts (Gravity Forms `3.3`/`3.6`, Contact Form 7
     * `your-name-first`/`your-name-last`).
     *
     * @return array{0: string, 1: string}
     */
    public function nameInputs(string $fieldId): array;

    /**
     * Posted name of a field, the adapter's field id. It is the field id itself, except where the
     * plugin lets an admin rename a field: Convert Forms posts the name, the id is its fixed key.
     */
    public function inputName(string $formId, string $fieldId): string;

    /**
     * Field kinds (Canvas::KINDS) the installed edition of the plugin can store. The builder does
     * not offer the others; sync() still refuses them (a layout copied from another site).
     *
     * @return list<string>
     */
    public function kinds(): array;

    /** The installed edition can store a form with Page break elements (WPForms Lite cannot). */
    public function pages(): bool;

    /** Admin URL of the form's entries ('' when the plugin keeps none). */
    public function entriesUrl(string $formId): string;
}
