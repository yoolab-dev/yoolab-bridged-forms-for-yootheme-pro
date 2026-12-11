<?php

declare(strict_types=1);

namespace Bfforms\Submit;

/** Which plugin form an element submits to, plus the element's own key. */
final class Binding
{
    public function __construct(
        public readonly string $provider,
        public readonly string $formId,
        public readonly string $key,
    ) {}
}
