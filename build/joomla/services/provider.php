<?php

declare(strict_types=1);

defined('_JEXEC') or exit;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\System\Bfforms\Extension\Bfforms;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, function (Container $container) {
            $plugin = new Bfforms(
                $container->get(DispatcherInterface::class),
                (array) PluginHelper::getPlugin('system', 'bfforms'),
            );
            $plugin->setApplication(Factory::getApplication());

            return $plugin;
        });
    }
};
