<?php

declare(strict_types=1);

namespace Bfforms\Joomla;

use Bfforms\Submit\RateLimiter;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;

/**
 * Fixed-window limiter on Joomla's cache, forced on even when the site's caching is off.
 * Buckets are already hashed by the caller: no IP is stored in clear.
 */
final class CacheRateLimiter implements RateLimiter
{
    public function __construct(
        private readonly int $limit = 10,
        private readonly int $windowMinutes = 10,
    ) {}

    public function hit(string $bucket): bool
    {
        $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', [
            'defaultgroup' => 'bfforms_rl',
            'caching' => true,
            'lifetime' => $this->windowMinutes,
        ]);
        if (!$cache instanceof OutputController) {
            // Fail open on an unexpected cache setup: the plugin's own checks still run.
            return true;
        }
        $key = substr($bucket, 0, 40);
        $count = (int) $cache->get($key);
        if ($count >= $this->limit) {
            return false;
        }
        // Like the WordPress limiter: each hit restarts the lifetime, which errs on the safe side.
        $cache->store((string) ($count + 1), $key);

        return true;
    }
}
