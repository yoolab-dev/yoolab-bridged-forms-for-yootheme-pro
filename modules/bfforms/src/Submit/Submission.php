<?php

declare(strict_types=1);

namespace Bfforms\Submit;

use Bfforms\Schema\Field;

/**
 * A submission the form plugin accepted: what listeners of Events::SUBMITTED receive.
 * It carries personal data (the values). Never log it, and store only what you need.
 */
final class Submission
{
    /**
     * @param string $id Random, new for every accepted submission; not the plugin's entry id.
     * @param string $formKey Key of the Form (or Bridged Form) element that was submitted.
     * @param list<Field> $fields The plugin form's fields, in its order.
     * @param array<string, string|list<string>> $values Field id => value as the visitor sent it. Files are not included.
     * @param int $acceptedAt Unix time at which the form plugin accepted it. For a replay this is later than the visitor's own click.
     * @param bool $replay Sent by a static export's queue after the site was unreachable.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $provider,
        public readonly string $formId,
        public readonly string $formKey,
        public readonly array $fields,
        public readonly array $values,
        public readonly int $acceptedAt,
        public readonly bool $replay = false,
    ) {}

    /**
     * Whether the visitor ticked this consent field. False for any other field, and for an inverted
     * one (Contact Form 7's `invert`, "tick to refuse"): not refusing is not agreeing.
     *
     * Ask about the one field the site owner chose for your purpose, never "any consent field": a
     * ticked box agrees to its own text only, and Convert Forms stores a one-choice Checkboxes field
     * ("Gift wrap") exactly like a consent.
     */
    public function consented(string $fieldId): bool
    {
        foreach ($this->fields as $field) {
            if ($field->id === $fieldId) {
                return $field->type === 'consent' && !$field->inverted && !in_array($this->values[$fieldId] ?? '', ['', '0', []], true);
            }
        }

        return false;
    }
}
