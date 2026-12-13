<?php

declare(strict_types=1);

namespace Bfforms;

use YOOtheme\Path;

/**
 * Script metadata for the plugin's JavaScript. Each script carries its own version (a short hash of
 * its content), so `?ver=` changes exactly when the file does: YOOtheme otherwise stamps every
 * script without a version with the theme's version (theme LoadThemeVersion listener), and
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
        $version = self::$versions[$path] ??= is_file($path) ? substr((string) hash_file('crc32b', $path), 0, 8) : null;

        return ['src' => $path, 'type' => 'module'] + ($version !== null ? ['version' => $version] : []);
    }
}
