<?php

declare(strict_types=1);

namespace Bfforms\Builder;

use Bfforms\Guard;
use Bfforms\I18n;
use YOOtheme\Config;

/**
 * Keeps a fault in one form (its fields, or its form plugin) away from the page around it. A form is
 * shown whole or not at all: one that lost a field would refuse every visitor, or tell the owner less
 * than the visitor meant to say.
 */
final class Contained
{
    /**
     * Guard::run() for code that prints: whatever it had started to print is thrown away too.
     *
     * @template T
     * @template F
     * @param callable(): T $run
     * @param F $fallback
     * @return T|F
     */
    public static function run(string $where, callable $run, mixed $fallback = null): mixed
    {
        $level = ob_get_level();
        try {
            return $run();
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            Guard::log($where, $e);

            return $fallback;
        }
    }

    /**
     * What $print prints. After a fault: nothing for visitors, a notice for whoever edits the page.
     *
     * @param callable(): void $print
     */
    public static function html(string $where, callable $print): string
    {
        $html = self::run($where, static function () use ($print): string {
            ob_start();
            $print();

            return (string) ob_get_clean();
        });

        return $html ?? (Guard::run('customizer', static fn(): bool => (bool) \YOOtheme\app(Config::class)->get('app.isCustomizer'), false)
            ? '<div class="uk-alert uk-alert-danger">' . htmlspecialchars(self::failed(), ENT_QUOTES) . '</div>'
            : '');
    }

    /** The fault may be in our texts too: then in English. */
    private static function failed(): string
    {
        $text = 'This form could not be shown, so visitors see the page without it. The PHP error log has the reason.';

        return Guard::run('customizer', static fn(): string => I18n::admin($text), $text);
    }
}
