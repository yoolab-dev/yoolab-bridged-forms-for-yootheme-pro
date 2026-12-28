<?php

declare(strict_types=1);

namespace YOOtheme;

/** Stands in for YOOtheme's event class: calls the listeners in order and lets their exceptions out. */
final class Event
{
    /** @var array<string, list<callable>> */
    public static array $listeners = [];

    public static function emit(string $event, mixed ...$arguments): mixed
    {
        foreach (self::$listeners[$event] ?? [] as $listener) {
            $listener(...$arguments);
        }

        return null;
    }
}
