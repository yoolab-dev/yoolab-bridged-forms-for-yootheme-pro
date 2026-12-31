<?php

declare(strict_types=1);

namespace Bfforms\WordPress;

use Bfforms\Value;
use Bfforms\Submit\RateLimiter;

/**
 * Fixed-window limiter. Buckets are already hashed by the caller: no IP is stored in clear.
 *
 * The count is incremented atomically, so a burst of parallel posts cannot slip past the limit
 * (review S7): with a persistent object cache, wp_cache_add + wp_cache_incr; otherwise one
 * `INSERT … ON DUPLICATE KEY UPDATE` on the options table. The rows use WordPress' transient
 * names (`_transient_…` + `_transient_timeout_…`), so its daily cleanup removes expired ones.
 */
final class TransientRateLimiter implements RateLimiter
{
    private const GROUP = 'bfforms_rl';

    public function __construct(
        private readonly int $limit = 10,
        private readonly int $windowSeconds = 600,
    ) {}

    public function hit(string $bucket): bool
    {
        $key = 'bfforms_rl_' . substr($bucket, 0, 40);

        return (wp_using_ext_object_cache() ? $this->cacheCount($key) : $this->optionCount($key)) <= $this->limit;
    }

    private function cacheCount(string $key): int
    {
        // add() only creates the counter (and its window) when absent; incr() is atomic.
        wp_cache_add($key, 0, self::GROUP, $this->windowSeconds);
        $count = wp_cache_incr($key, 1, self::GROUP);

        return is_int($count) ? $count : 1;
    }

    private function optionCount(string $key): int
    {
        $wpdb = Database::get();
        $now = time();
        $value = '_transient_' . $key;
        $timeout = '_transient_timeout_' . $key;

        // The window starts at the first hit; an expired window restarts at zero. The table's name goes in as %i, like
        // every value: the query itself is a fixed text. prepare() declares "no query" too; query() refuses an empty one.
        $wpdb->query((string) $wpdb->prepare(
            "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            $wpdb->options,
            $timeout,
            (string) ($now + $this->windowSeconds),
        ));
        $expires = Value::int($wpdb->get_var($wpdb->prepare('SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $timeout)));
        if ($expires < $now) {
            $wpdb->query((string) $wpdb->prepare('UPDATE %i SET option_value = %s WHERE option_name = %s', $wpdb->options, (string) ($now + $this->windowSeconds), $timeout));
            $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE option_name = %s', $wpdb->options, $value));
        }

        // LAST_INSERT_ID(expr) hands this connection its own incremented value, so parallel
        // requests never read each other's count. MySQL reports 1 affected row for the first
        // insert, 2 for an update.
        $affected = $wpdb->query((string) $wpdb->prepare(
            "INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, '1', 'off')
             ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID(CAST(option_value AS UNSIGNED) + 1)",
            $wpdb->options,
            $value,
        ));

        if (!is_int($affected)) {
            throw new \RuntimeException('bfforms: the rate limit could not be counted');
        }

        return $affected === 2 ? Value::int($wpdb->get_var('SELECT LAST_INSERT_ID()')) : 1;
    }
}
