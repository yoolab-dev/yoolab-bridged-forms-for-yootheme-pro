<?php

declare(strict_types=1);

namespace Bfforms;

use YOOtheme\Config;

/**
 * The texts visitors read: one JSON file per locale in `languages/`, keyed by the English text, as YOOtheme's own files
 * are. A site can add a language or change a text in a folder of its own (addDirectory), which updates do not touch.
 * Messages of the form plugin are never looked up here: they are the plugin's, already in its language.
 */
final class I18n
{
    /** What bfforms.js says by itself, by status. */
    private const SCRIPT = [
        'sent' => 'Thank you, your message has been sent.',
        'invalid' => 'Some fields are not valid. Please check them and send again.',
        'rate_limited' => 'Too many submissions. Try again in a few minutes.',
        'error' => 'The form could not be sent. Please try again later.',
        'network' => 'The form could not be sent. Check your connection and try again.',
    ];

    /** @var list<string> */
    private static array $directories = [];

    /** @var (\Closure(): string)|null */
    private static ?\Closure $current = null;

    private static string $page = '';

    /** @var array<string, array<string, string>> */
    private static array $texts = [];

    /** A folder of the site with `<locale>.json` files; its texts win over ours. */
    public static function addDirectory(string $directory): void
    {
        self::$directories[] = $directory;
        self::$texts = [];
    }

    /** @param \Closure(): string $current the CMS's locale at the moment it is asked, instead of YOOtheme's early copy */
    public static function follow(\Closure $current): void
    {
        self::$current = $current;
    }

    /** The locale of the page a form was sent from: the submit address is the same for every language. */
    public static function usePage(mixed $locale): void
    {
        self::$page = is_string($locale) && self::valid($locale) ? $locale : '';
    }

    /** Forgets everything set here (tests). */
    public static function reset(): void
    {
        [self::$directories, self::$current, self::$page, self::$texts] = [[], null, '', []];
    }

    /**
     * The text in the visitor's language, or as it is. Not escaped.
     *
     * @param array<string, int|string> $parameters `%name%` => value
     */
    public static function t(string $text, array $parameters = []): string
    {
        $locale = self::locale();
        $text = (self::$texts[$locale] ??= self::load($locale))[$text] ?? $text;

        return $parameters === [] ? $text : strtr($text, array_map(strval(...), $parameters));
    }

    public static function locale(): string
    {
        if (self::$page !== '') {
            return self::$page;
        }
        try {
            $locale = strtr(self::$current !== null ? (self::$current)() : Value::text(\YOOtheme\app(Config::class)->get('locale.code')), '-', '_');
        } catch (\Throwable) {
            $locale = '';
        }

        return self::valid($locale) ? $locale : 'en_GB';
    }

    /** JSON for bfforms.js; '' when it already says the same. */
    public static function script(): string
    {
        $texts = array_map(self::t(...), self::SCRIPT);

        return $texts === self::SCRIPT ? '' : json_encode($texts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** A locale names a file: nothing else than letters, digits and underscores. */
    private static function valid(string $locale): bool
    {
        return preg_match('/^[a-z]{2,3}(_[A-Za-z0-9]{1,16}){0,3}$/D', $locale) === 1;
    }

    /** @return array<string, string> */
    private static function load(string $locale): array
    {
        $texts = [];
        foreach ([dirname(__DIR__) . '/languages', ...self::$directories] as $directory) {
            $data = is_file($file = self::file($directory, $locale)) ? json_decode((string) file_get_contents($file), true) : null;
            $texts = array_filter(is_array($data) ? $data : [], static fn(mixed $text): bool => is_string($text) && $text !== '') + $texts;
        }

        /** @var array<string, string> $texts */
        return $texts;
    }

    /** Spanish of Mexico without a file of its own reads the Spanish one, not English. */
    private static function file(string $directory, string $locale): string
    {
        $exact = "{$directory}/{$locale}.json";

        return is_file($exact) ? $exact : (glob($directory . '/' . strtok($locale, '_') . '_*.json') ?: [$exact])[0];
    }
}
