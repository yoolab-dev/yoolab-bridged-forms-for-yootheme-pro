<?php

declare(strict_types=1);

namespace Bfforms;

use YOOtheme\Config;

/**
 * The plugin's texts in two languages: what visitors read follows the page (`t`, `languages/<locale>.json`), what the
 * person who designs the form reads follows the administrator (`admin`, `languages/admin/<locale>.json`). Two files, so
 * neither the customizer nor a page ever gets the other's texts. Both are keyed by the English text, as YOOtheme's own
 * files are. A site can add a language or change a text in a folder of its own (addDirectory), which updates do not touch.
 * Messages of the form plugin are never looked up here: they are the plugin's, already in its language.
 */
final class I18n
{
    /** How our own exceptions begin. */
    private const PREFIX = 'bfforms: ';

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

    /** @var (\Closure(): string)|null */
    private static ?\Closure $admin = null;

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

    /** @param \Closure(): string $admin the administrator's locale, also while the preview shows a page in the site's */
    public static function followAdmin(\Closure $admin): void
    {
        self::$admin = $admin;
    }

    /** The locale of the page a form was sent from: the submit address is the same for every language. */
    public static function usePage(mixed $locale): void
    {
        self::$page = is_string($locale) && self::valid($locale) ? $locale : '';
    }

    /** Forgets everything set here (tests). */
    public static function reset(): void
    {
        [self::$directories, self::$current, self::$admin, self::$page, self::$texts] = [[], null, null, '', []];
    }

    /**
     * The text in the visitor's language, or as it is. Not escaped.
     *
     * @param array<string, int|string> $parameters `%name%` => value
     */
    public static function t(string $text, array $parameters = []): string
    {
        return self::fill(self::texts('', self::locale())[$text] ?? $text, $parameters);
    }

    /**
     * The text in the administrator's language, or as it is. Only for the customizer and the administration. Not escaped.
     *
     * @param array<string, int|string> $parameters `%name%` => value
     */
    public static function admin(string $text, array $parameters = []): string
    {
        return self::fill(self::texts('/admin', self::adminLocale())[$text] ?? $text, $parameters);
    }

    /**
     * An error or a notice in the administrator's language. It is written in English, because the log and the layout keep
     * it, and its values are already filled in: a text with `%s` is found by its shape.
     */
    public static function message(string $english): string
    {
        if (str_starts_with($english, self::PREFIX)) {
            return self::PREFIX . self::message(substr($english, strlen(self::PREFIX)));
        }
        $texts = self::texts('/admin', self::adminLocale());
        if (isset($texts[$english])) {
            return $texts[$english];
        }
        foreach ($texts as $key => $text) {
            if (str_contains($key, '%s')
                && preg_match('/^' . str_replace('%s', '(.+)', preg_quote($key, '/')) . '$/Ds', $english, $values) === 1) {
                return self::format($text, array_slice($values, 1)) ?? $english;
            }
        }

        return $english;
    }

    /** @return list<string> the files with the administrator's texts in a language, a later one wins; none that is damaged */
    public static function adminFiles(string $locale): array
    {
        return self::valid($locale) ? array_values(array_filter(self::files('/admin', $locale), static fn(string $file): bool => self::read($file) !== [])) : [];
    }

    public static function locale(): string
    {
        if (self::$page !== '') {
            return self::$page;
        }

        return self::ask(self::$current ?? static fn(): string => Value::text(\YOOtheme\app(Config::class)->get('locale.code')));
    }

    private static function adminLocale(): string
    {
        return self::$admin !== null ? self::ask(self::$admin) : 'en_GB';
    }

    /** @param \Closure(): string $source */
    private static function ask(\Closure $source): string
    {
        try {
            $locale = strtr($source(), '-', '_');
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

    /** @param array<string, int|string> $parameters */
    private static function fill(string $text, array $parameters): string
    {
        return $parameters === [] ? $text : strtr($text, array_map(strval(...), $parameters));
    }

    /**
     * Null when the translation (a site may have its own) asks for more values than the text has.
     *
     * @param array<string> $values
     */
    private static function format(string $text, array $values): ?string
    {
        try {
            return vsprintf($text, $values);
        } catch (\ValueError) {
            return null;
        }
    }

    /**
     * @param ''|'/admin' $folder below each `languages` folder
     * @return array<string, string>
     */
    private static function texts(string $folder, string $locale): array
    {
        return self::$texts[$folder . $locale] ??= array_reduce(self::files($folder, $locale), static fn(array $texts, string $file): array => self::read($file) + $texts, []);
    }

    /** @return array<string, string> empty when the file is damaged: English */
    private static function read(string $file): array
    {
        $data = json_decode((string) file_get_contents($file), true);

        /** @var array<string, string> */
        return array_filter(is_array($data) ? $data : [], static fn(mixed $text): bool => is_string($text) && $text !== '');
    }

    /** @return list<string> ours first, then the site's own */
    private static function files(string $folder, string $locale): array
    {
        $files = array_map(static fn(string $directory): ?string => self::file($directory . $folder, $locale), [dirname(__DIR__) . '/languages', ...self::$directories]);

        return array_values(array_filter($files, is_string(...)));
    }

    /** Spanish of Mexico without a file of its own reads the Spanish one, not English. */
    private static function file(string $directory, string $locale): ?string
    {
        $exact = "{$directory}/{$locale}.json";

        return is_file($exact) ? $exact : (glob($directory . '/' . strtok($locale, '_') . '_*.json') ?: [null])[0];
    }
}
