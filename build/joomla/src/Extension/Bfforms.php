<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\Bfforms\Extension;

defined('_JEXEC') or exit;

use Bfforms\Guard;
use Bfforms\Joomla\Definitions\AdminScreen;
use Joomla\CMS\Event\Menu\PreprocessMenuItemsEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class Bfforms extends CMSPlugin implements SubscriberInterface
{
    /** @return array<string, string|array{string, int}> */
    public static function getSubscribedEvents(): array
    {
        return [
            // YOOtheme boots on this event at Priority::HIGH. The dispatcher sorts listeners by
            // priority, so this runs after it whatever the plugin order in the admin.
            'onAfterInitialise' => ['onAfterInitialise', Priority::LOW],
            // Components → Bridged Forms (com_ajax). Subscribed here and not in the module's
            // bootstrap: com_ajax inspects the listener's method, which YOOtheme wraps in a closure.
            'onAjaxBfforms' => 'onAjaxBfforms',
            'onPreprocessMenuItems' => 'onPreprocessMenuItems',
        ];
    }

    public function onAfterInitialise(): void
    {
        // YOOtheme Pro is not installed: stay inert.
        if (!class_exists(Application::class, false) || !$this->autoload()) {
            return;
        }
        try {
            Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
        } catch (\Throwable $e) {
            self::failed($e);
        }
    }

    public function onAjaxBfforms(AjaxEvent $event): void
    {
        // com_ajax checks neither permissions nor tokens: AdminScreen does. Its refusals are
        // exceptions Joomla answers (403), and an administrator's own action may fail loudly.
        if (class_exists(Application::class, false) && $this->autoload()) {
            $event->addResult(\YOOtheme\app(AdminScreen::class)->handle());
        }
    }

    public function onPreprocessMenuItems(PreprocessMenuItemsEvent $event): void
    {
        // YOOtheme starts only on some admin pages, the sidebar is on all of them.
        if (PluginHelper::isEnabled('system', 'yootheme') && $this->autoload()) {
            Guard::run('menu', static fn() => AdminScreen::menu($event));
        }
    }

    /** False while the plugin's files are incomplete (an interrupted update): the site goes on without it. */
    private function autoload(): bool
    {
        $file = dirname(__DIR__, 2) . '/vendor/autoload.php';
        try {
            // Requiring a missing file ends the request; no catch would see it.
            is_file($file) || throw new \RuntimeException('Missing file: vendor/autoload.php');
            require_once $file;

            return class_exists(Guard::class);
        } catch (\Throwable $e) {
            self::failed($e);

            return false;
        }
    }

    /** No class of ours can be relied on here. */
    private static function failed(\Throwable $e): void
    {
        error_log('bfforms ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
