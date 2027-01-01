<?php

/**
 * Runs when the plugin is deleted from Plugins. Removes only technical data: the definitions index
 * flag and meta, and the rate-limit counters. Form definitions (bfforms_form posts) stay, since
 * layouts may point to them, and so do the forms in the form plugin (Gravity Forms, Contact Form 7,
 * WPForms, Fluent Forms), which own the entries, with their ownership marker (GF `bfforms.owner`, CF7 and WPForms
 * post meta and Fluent Forms form meta `_bfforms_owner`): it holds a definition's form key, so a reinstall keeps every form in sync.
 * The same goes for the mark on a CF7 mail this plugin wrote (`_bfforms_mail`).
 */

defined('WP_UNINSTALL_PLUGIN') || exit();

$bfformsUninstallSite = static function (): void {
    global $wpdb;

    delete_option('bfforms_definitions_indexed');
    delete_post_meta_by_key('_bfforms_form_id');

    // Rate-limit counters (TransientRateLimiter): rows named like transients, so drop both halves.
    foreach (['_transient_bfforms_rl_', '_transient_timeout_bfforms_rl_'] as $prefix) {
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like($prefix) . '%',
        ));
    }
};

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $bfformsSiteId) {
        switch_to_blog((int) $bfformsSiteId);
        $bfformsUninstallSite();
        restore_current_blog();
    }
} else {
    $bfformsUninstallSite();
}
