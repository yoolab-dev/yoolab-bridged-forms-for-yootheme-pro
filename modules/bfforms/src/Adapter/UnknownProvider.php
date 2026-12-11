<?php

declare(strict_types=1);

namespace Bfforms\Adapter;

final class UnknownProvider extends \RuntimeException
{
    public static function for(string $provider): self
    {
        return new self(sprintf('Unknown form provider "%s".', $provider));
    }
}
