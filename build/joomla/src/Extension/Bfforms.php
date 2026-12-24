<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\Bfforms\Extension;

defined('_JEXEC') or exit;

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
        if (!class_exists(Application::class, false)) {
            return;
        }

        require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

        Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
    }

    public function onAjaxBfforms(AjaxEvent $event): void
    {
        // com_ajax checks neither permissions nor tokens: AdminScreen does.
        if (class_exists(Application::class, false)) {
            $event->addResult(\YOOtheme\app(AdminScreen::class)->handle());
        }
    }

    public function onPreprocessMenuItems(PreprocessMenuItemsEvent $event): void
    {
        // YOOtheme starts only on some admin pages, the sidebar is on all of them.
        if (PluginHelper::isEnabled('system', 'yootheme')) {
            require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
            AdminScreen::menu($event);
        }
    }
}
