<?php

declare(strict_types=1);

namespace Bfforms\Forward;

/** Default: no static-export connector, so every forwarded request is refused. */
final class NoForwardTrust implements ForwardTrust
{
    public function verify(#[\SensitiveParameter] string $candidate): bool
    {
        return false;
    }
}
