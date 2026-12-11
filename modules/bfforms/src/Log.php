<?php

declare(strict_types=1);

namespace Bfforms;

/**
 * One JSON object per line on PHP's error log. Callers pass ids and outcomes only — never
 * field values, emails, IPs or tokens. `info` is written only when BFFORMS_DEBUG is set
 * (env var or constant), so production logs carry warnings and errors.
 */
final class Log
{
    /** @param array<string, scalar> $context */
    public static function write(string $level, array $context): void
    {
        if ($level === 'info' && !self::debug()) {
            return;
        }
        error_log((string) json_encode(['level' => $level, 'source' => 'bfforms'] + $context, JSON_UNESCAPED_SLASHES));
    }

    private static function debug(): bool
    {
        return (\defined('BFFORMS_DEBUG') && \constant('BFFORMS_DEBUG')) || in_array(getenv('BFFORMS_DEBUG'), ['1', 'true'], true);
    }
}
