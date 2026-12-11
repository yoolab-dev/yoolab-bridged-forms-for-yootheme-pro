<?php

declare(strict_types=1);

namespace Bfforms\Submit;

/** Fallback for CMSs without a storage-backed limiter yet (Joomla until F4). */
final class NoRateLimit implements RateLimiter
{
    public function hit(string $bucket): bool
    {
        return true;
    }
}
