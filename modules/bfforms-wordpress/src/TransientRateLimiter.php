<?php

declare(strict_types=1);

namespace Bfforms\WordPress;

use Bfforms\Submit\RateLimiter;

/**
 * Fixed-window limiter on WordPress transients (object cache when present, options table
 * otherwise). Buckets are already hashed by the caller: no IP is stored in clear.
 */
final class TransientRateLimiter implements RateLimiter
{
    public function __construct(
        private readonly int $limit = 10,
        private readonly int $windowSeconds = 600,
    ) {}

    public function hit(string $bucket): bool
    {
        $key = 'bfforms_rl_' . substr($bucket, 0, 40);
        $count = (int) get_transient($key);
        if ($count >= $this->limit) {
            return false;
        }
        // The window starts at the first hit; later hits keep its remaining lifetime only
        // approximately (WordPress has no "increment keeping TTL"), which errs on the safe side.
        set_transient($key, $count + 1, $this->windowSeconds);

        return true;
    }
}
