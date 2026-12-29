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
    /** @param array<string, mixed> $context */
    public static function write(string $level, array $context): void
    {
        if ($level === 'info' && !self::debug()) {
            return;
        }
        error_log((string) json_encode(['level' => $level, 'source' => 'bfforms'] + $context, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * What a log line may say about an exception: never its message, which may quote submitted values.
     *
     * @return array{exception: string, code: int, at: string}
     */
    public static function fault(\Throwable $e): array
    {
        return ['exception' => $e::class, 'code' => (int) $e->getCode(), 'at' => basename($e->getFile()) . ':' . $e->getLine()];
    }

    private static function debug(): bool
    {
        return (\defined('BFFORMS_DEBUG') && \constant('BFFORMS_DEBUG')) || in_array(getenv('BFFORMS_DEBUG'), ['1', 'true'], true);
    }
}
