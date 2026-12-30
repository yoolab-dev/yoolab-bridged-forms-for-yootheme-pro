<?php

declare(strict_types=1);

namespace Bfforms;

use YOOtheme\Path;

/**
 * Metadata for the plugin's scripts and stylesheet. Each file carries its own version (a short hash of
 * its content), so `?ver=` changes exactly when the file does: YOOtheme otherwise stamps every
 * file without a version with the theme's version (theme LoadThemeVersion listener), and
 * browsers would keep an old file after a plugin update.
 */
final class Assets
{
    /** @var array<string, string|null> */
    private static array $versions = [];

    /**
     * @param string $file path relative to $dir, as for Path::get
     * @return array{src: string, type: 'module', version?: string}
     */
    public static function module(string $file, string $dir): array
    {
        $path = Path::get($file, $dir);

        return ['src' => $path, 'type' => 'module'] + self::version($path);
    }

    /**
     * A stylesheet file: YOOtheme drops inline styles on Joomla without an error.
     *
     * @return array{href: string, version?: string}
     */
    public static function style(string $file, string $dir): array
    {
        $path = Path::get($file, $dir);

        return ['href' => $path] + self::version($path);
    }

    /** @return array{version?: string} */
    private static function version(string $path): array
    {
        $version = self::$versions[$path] ??= is_file($path) ? substr((string) hash_file('crc32b', $path), 0, 8) : null;

        return $version !== null ? ['version' => $version] : [];
    }
}
