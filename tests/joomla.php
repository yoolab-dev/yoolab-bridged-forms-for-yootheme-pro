<?php

declare(strict_types=1);

/** The Joomla types the installer script (build/joomla/script.php) names, and the constants it reads. */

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
    }
}

namespace Joomla\CMS {
    /** The application of the installer: it only collects the messages. */
    class Factory
    {
        /** @var list<array{string, string}> */
        public static array $messages = [];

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
