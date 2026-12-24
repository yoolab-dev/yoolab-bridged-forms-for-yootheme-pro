<?php

declare(strict_types=1);

namespace Bfforms\WordPress;

/**
 * Migration from the folder "bfforms" (releases up to 0.5.0): WordPress lists that copy as a second
 * plugin. Both use the same classes, elements and data, so they must never run together. Deleting the
 * older one is safe: its uninstall.php keeps the designs, and the index it drops is rebuilt.
 *
 * Loaded by the entry file before the autoloader, so it uses no other class of the plugin.
 */
final class OlderCopy
{
    public const PLUGIN = 'bfforms/bfforms.php';

    /** Active on this site or network-wide, and really this plugin (another one may use the folder). */
    public static function isActive(): bool
    {
        $network = is_multisite() ? (array) get_site_option('active_sitewide_plugins', []) : [];

        return (in_array(self::PLUGIN, (array) get_option('active_plugins', []), true) || isset($network[self::PLUGIN]))
            && is_file(WP_PLUGIN_DIR . '/bfforms/modules/bfforms/bootstrap.php');
    }

    public static function notice(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__('Yoolab Bridged Forms for YOOtheme Pro: an older copy of this plugin (folder "bfforms") is still active, so this copy waits. Keep this copy active, deactivate the older one, then delete it: your forms and settings are kept.', 'yoolab-bridged-forms-for-yootheme-pro'),
        );
    }
}
