<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\Bfforms\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Plugin\CMSPlugin;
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
}
