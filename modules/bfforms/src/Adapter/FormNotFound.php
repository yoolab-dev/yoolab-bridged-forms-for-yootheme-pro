<?php

declare(strict_types=1);

namespace Bfforms\Adapter;

final class FormNotFound extends \RuntimeException
{
    public static function for(string $provider, string $formId): self
    {
        return new self(sprintf('Form "%s" not found in provider "%s".', $formId, $provider));
    }
}
