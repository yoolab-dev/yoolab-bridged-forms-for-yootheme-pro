<?php

declare(strict_types=1);

namespace Bfforms\Builder;

/**
 * A FormWriter with something to tell the editor about one of its forms as the plugin has it now: mail that is switched
 * off, a plugin too old to be used. Asked in the builder only, each time the form is shown there.
 */
interface FormAdvisor
{
    /** @return list<array{text: string, link: string, url: string}> what to say, and where to change it ('' = nowhere) */
    public function advice(string $formId): array;
}
