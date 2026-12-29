<?php

defined('_JEXEC') || exit();

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;

/**
 * Installer script: refuses PHP or Joomla below the plugin's floor. Joomla ignores a minimum PHP in
 * the install manifest (<php_minimum> only filters the update feed), so this is the only guard.
 * Keep the minimums in step with the update XML that bin/build.sh writes.
 */
class PlgSystemBfformsInstallerScript
{
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        // The plugin's code targets PHP 8.4 and would break every request on older PHP with a
        // parse error.
        if ($type === 'uninstall') {
            return true;
        }

        $problem = match (true) {
            PHP_VERSION_ID < 80400 => 'needs PHP 8.4 or newer (this site runs ' . PHP_VERSION . ')',
            version_compare(JVERSION, '5.4', '<') => 'needs Joomla 5.4 or newer (this site runs ' . JVERSION . ')',
            default => '',
        };
        if ($problem === '') {
            return true;
        }

        Factory::getApplication()->enqueueMessage(
            htmlspecialchars('Yoolab Bridged Forms for YOOtheme Pro ' . $problem . '. Nothing was installed.', ENT_QUOTES, 'UTF-8'),
            'error',
        );

        return false;
    }
}
