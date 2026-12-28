<?php

declare(strict_types=1);

namespace Bfforms\Builder;

/**
 * A Form element whose form was just written to the form plugin: what listeners of Events::SYNCED
 * receive. A submission names its form (provider + form id) but not the element's settings, so an
 * add-on that adds settings to the Form element stores them here, under that pair.
 */
final class SyncedForm
{
    /**
     * @param array<string, mixed> $props The Form element's settings as they are being saved.
     * @param list<array{ids: list<string>, kind: string, props: array<string, mixed>}> $fields The Form field elements in
     *        order. `ids`: the ids a Submission uses for that field (two for a Name: first, last), which are not
     *        always the element's own `field_id`. `kind`: '' for a Plugin field.
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $formId,
        public readonly string $formKey,
        public readonly array $props,
        public readonly array $fields = [],
    ) {}

    public static function of(FormWriter $writer, string $formId, \stdClass $canvas): self
    {
        $props = (array) $canvas->props;
        $fields = [];
        foreach (Canvas::fields($canvas) as ['node' => $node]) {
            $field = (array) ($node->props ?? []);
            $id = (string) ($field['field_id'] ?? '');
            if ($id === '') {
                continue;
            }
            $kind = ($node->type ?? '') === Canvas::INPUT ? (string) ($field['field_kind'] ?? 'text') : '';
            $fields[] = ['ids' => $kind === 'name' ? $writer->nameInputs($id) : [$writer->inputName($formId, $id)], 'kind' => $kind, 'props' => $field];
        }

        return new self($writer->provider(), $formId, (string) ($props['form_key'] ?? ''), $props, $fields);
    }
}
