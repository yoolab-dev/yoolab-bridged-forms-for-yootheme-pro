<?php

defined('_JEXEC') || exit();

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;

/**
 * Installer script: refuses PHP below the plugin's floor. Joomla ignores a minimum PHP in the
 * install manifest (<php_minimum> only filters the update feed), so this is the only guard.
 */
class PlgSystemBfformsInstallerScript
{
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        // The plugin's code targets PHP 8.3 and would break every request on older PHP with a
        // parse error.
        if ($type === 'uninstall' || PHP_VERSION_ID >= 80300) {
            return true;
        }

        Factory::getApplication()->enqueueMessage(
            htmlspecialchars('Bridged Forms for YOOtheme Pro needs PHP 8.3 or newer (this site runs ' . PHP_VERSION . '). Nothing was installed.', ENT_QUOTES, 'UTF-8'),
            'error',
        );

        return false;
    }
}
