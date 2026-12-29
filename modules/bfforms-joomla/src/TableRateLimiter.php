<?php

declare(strict_types=1);

namespace Bfforms\Joomla;

use Bfforms\Log;
use Bfforms\Submit\RateLimiter;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Fixed-window limiter on `#__bfforms_limits`. Buckets are already hashed by the caller: no IP is
 * stored in clear.
 *
 * Every step that lets a request through is one conditional statement, so a burst of parallel posts
 * cannot slip past the limit. Until 0.7.1 the count lived in Joomla's cache, read and then written.
 */
final class TableRateLimiter implements RateLimiter
{
    private const TABLE = '#__bfforms_limits';

    public function __construct(
        private readonly int $limit = 10,
        private readonly int $windowSeconds = 600,
    ) {}

    public function hit(string $bucket): bool
    {
        try {
            return $this->count(Factory::getContainer()->get(DatabaseInterface::class), substr($bucket, 0, 64));
        } catch (\RuntimeException $e) {
            // Fail open (a missing table, a database at its limits): the other checks still run. Said
            // in the log, so a site running without its rate limit knows it.
            Log::write('warning', ['event' => 'bfforms.ratelimit.unavailable', 'exception' => $e::class, 'code' => (int) $e->getCode()]);

            return true;
        }
    }

    private function count(DatabaseInterface $db, string $bucket): bool
    {
        // Copies for bind(), which takes references and may leave them as strings (PostgreSQL).
        $now = time();
        $expires = $now + $this->windowSeconds;
        $limit = $this->limit;
        [$table, $id, $hits, $until] = [$db->quoteName(self::TABLE), $db->quoteName('bucket'), $db->quoteName('hits'), $db->quoteName('expires')];

        for ($try = 0; $try < 3; $try++) {
            // An open window with room left.
            $query = $db->getQuery(true)->update($table)->set("$hits = $hits + 1")
                ->where("$id = :bucket")->where("$until > :now")->where("$hits < :limit")
                ->bind(':bucket', $bucket)->bind(':now', $now, ParameterType::INTEGER)->bind(':limit', $limit, ParameterType::INTEGER);
            if (self::changed($db, $query)) {
                return true;
            }

            // A window that ended starts again.
            $query = $db->getQuery(true)->update($table)->set("$hits = 1")->set("$until = :expires")
                ->where("$id = :bucket")->where("$until <= :now")
                ->bind(':expires', $expires, ParameterType::INTEGER)->bind(':bucket', $bucket)->bind(':now', $now, ParameterType::INTEGER);
            if (self::changed($db, $query)) {
                return true;
            }

            // Neither: the window is full, or this is the bucket's first hit.
            $query = $db->getQuery(true)->select($hits)->from($table)->where("$id = :bucket")->bind(':bucket', $bucket);
            $count = $db->setQuery($query)->loadResult();
            if (is_numeric($count) && (int) $count >= $this->limit) {
                return false;
            }
            if ($count === null) {
                try {
                    $query = $db->getQuery(true)->insert($table)->columns([$id, $hits, $until])->values(':bucket, 1, :expires')
                        ->bind(':bucket', $bucket)->bind(':expires', $expires, ParameterType::INTEGER);
                    $db->setQuery($query)->execute();
                    $this->forgetOld($db);

                    return true;
                } catch (\RuntimeException) {
                    // Another request created the row first: count in it.
                }
            }
        }

        return false;
    }

    private static function changed(DatabaseInterface $db, \Joomla\Database\QueryInterface $query): bool
    {
        $db->setQuery($query)->execute();

        return $db->getAffectedRows() === 1;
    }

    /** One new bucket in fifty removes the windows that ended, so the table stays small. */
    private function forgetOld(DatabaseInterface $db): void
    {
        if (random_int(1, 50) !== 1) {
            return;
        }
        $now = time();
        $query = $db->getQuery(true)->delete($db->quoteName(self::TABLE))->where($db->quoteName('expires') . ' <= :now')
            ->bind(':now', $now, ParameterType::INTEGER);
        try {
            $db->setQuery($query)->execute();
        } catch (\RuntimeException) {
            // The next one cleans up.
        }
    }
}
