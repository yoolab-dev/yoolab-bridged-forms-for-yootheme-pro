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
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $formId,
        public readonly string $formKey,
        public readonly array $props,
    ) {}
}
