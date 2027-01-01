<?php

declare(strict_types=1);

/** The Joomla types the installer script (build/joomla/script.php) and the database helper (Db) name, and the constants. */

namespace Joomla\CMS\Installer {
    defined('_JEXEC') || define('_JEXEC', 1);
    defined('JVERSION') || define('JVERSION', '4.4.14'); // a site the script refuses

    class InstallerAdapter {}

    interface InstallerScriptInterface
    {
        public function install(InstallerAdapter $adapter): bool;

        public function update(InstallerAdapter $adapter): bool;

        public function uninstall(InstallerAdapter $adapter): bool;

        public function preflight(string $type, InstallerAdapter $adapter): bool;

        public function postflight(string $type, InstallerAdapter $adapter): bool;
    }
}

namespace Joomla\CMS\Language {
    abstract class Text
    {
        /** @var array<string, string> */
        public static array $texts = [];

        /** Joomla gives the key back when no language file has it. */
        public static function _(string $key): string
        {
            return self::$texts[$key] ?? $key;
        }
    }
}

namespace Joomla\DI {
    interface ServiceProviderInterface
    {
        public function register(Container $container): void;
    }

    /** Keeps what the script registers, so a test can call it. */
    class Container
    {
        /** @var array<string, mixed> */
        public array $services = [];

        public function set(string $key, mixed $value): static
        {
            $this->services[$key] = $value;

            return $this;
        }

        public function get(string $key): mixed
        {
            return $this->services[$key] ?? null;
        }
    }
}

namespace Joomla\Database {
    interface QueryInterface {}

    /** What Joomla 5.4 declares: no createQuery(). */
    interface DatabaseInterface
    {
        public function getQuery(bool $new = false): QueryInterface;

        /** @return array<mixed>|string */
        public function quoteName(mixed $name, mixed $as = null): array|string;
    }

    /** What every site has: a driver, which has createQuery() on both lines. */
    abstract class DatabaseDriver implements DatabaseInterface
    {
        abstract public function createQuery(): QueryInterface;
    }
}

namespace Joomla\CMS {
    /** The application of the installer: it only collects the messages. */
    class Factory
    {
        /** @var list<array{string, string}> */
        public static array $messages = [];

        public static ?\Joomla\DI\Container $container = null;

        public static function getContainer(): \Joomla\DI\Container
        {
            return self::$container ??= new \Joomla\DI\Container();
        }

        public static function getApplication(): object
        {
            return new class {
                public function enqueueMessage(string $message, string $type = 'message'): void
                {
                    Factory::$messages[] = [$message, $type];
                }
            };
        }
    }
}
