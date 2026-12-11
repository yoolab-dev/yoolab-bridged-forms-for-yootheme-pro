<?php

declare(strict_types=1);

namespace Bfforms\Submit;

/** Counts submissions per bucket (hashed IP + form) in a fixed window. */
interface RateLimiter
{
    /** Records one attempt; false when the bucket is already over its limit. */
    public function hit(string $bucket): bool;
}
