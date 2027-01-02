<?php

/**
 * Plugin Name: Yoolab Bridged Forms for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-bridged-forms-for-yootheme-pro
 * Description: Design forms in the YOOtheme Pro builder; an existing form plugin (Contact Form 7, …) keeps processing them.
 * Version: {{VERSION}}
 * Author: Yoolab
 * Author URI: https://yoolab.dev
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-bridged-forms-for-yootheme-pro
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Update URI: https://github.com/yoolab-dev/yoolab-bridged-forms-for-yootheme-pro
 */

defined('ABSPATH') || exit();

use Bfforms\WordPress\OlderCopy;
use Bfforms\WordPress\Updates;
use YOOtheme\Application;

// WordPress reads the .mo file of the exact language only: German (formal), Mexican Spanish and the like get ours.
add_filter('load_textdomain_mofile', static function ($file, $domain) {
    if ($domain !== 'yoolab-bridged-forms-for-yootheme-pro' || !is_string($file) || is_file($file) || preg_match('/-(de|es|pt)_\w+\.mo$/D', $file, $language) !== 1) {
        return $file;
    }

    return __DIR__ . '/languages/yoolab-bridged-forms-for-yootheme-pro-' . ['de' => 'de_DE', 'es' => 'es_ES', 'pt' => 'pt_BR'][$language[1]] . '.mo';
}, 10, 2);

// First and on its own, so a release that breaks can still be replaced from the dashboard. Not in a WordPress.org build.
if (is_file(__DIR__ . '/modules/bfforms-wordpress/src/Updates.php')) {
    require_once __DIR__ . '/modules/bfforms-wordpress/src/Updates.php';
    (new Updates(
        plugin_basename(__FILE__),
        'https://github.com/yoolab-dev/yoolab-bridged-forms-for-yootheme-pro',
        'yoolab-bridged-forms-for-yootheme-pro',
        'Yoolab Bridged Forms for YOOtheme Pro',
    ))->register();
}

// A damaged installation (an interrupted update): the site goes on without the plugin. No class of
// ours can be relied on here.
$bfformsFailed = static function (\Throwable $e): void {
    error_log('bfforms ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    add_action('admin_notices', static function (): void {
        if (current_user_can('activate_plugins')) {
            echo '<div class="notice notice-error"><p>' . esc_html__('Yoolab Bridged Forms could not start, so pages show no forms. The PHP error log has the reason; installing the plugin again usually repairs it.', 'yoolab-bridged-forms-for-yootheme-pro') . '</p></div>';
        }
    });
};
// Requiring a missing file ends the request; no catch would see it.
$bfformsRequire = static function (string $file): void {
    is_file(__DIR__ . $file) || throw new \RuntimeException('Missing file: ' . $file);
    require_once __DIR__ . $file;
};

try {
    // Up to 0.5.0 the plugin lived in the folder "bfforms", so WordPress lists both. This copy waits until
    // the older one is deactivated, and says so.
    $bfformsRequire('/modules/bfforms-wordpress/src/OlderCopy.php');
    if (OlderCopy::isActive()) {
        add_action('admin_notices', [OlderCopy::class, 'notice']);
        add_action('network_admin_notices', [OlderCopy::class, 'notice']);

        return;
    }
} catch (\Throwable $e) {
    $bfformsFailed($e);

    return;
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', static function () use ($bfformsRequire, $bfformsFailed): void {
    // YOOtheme Pro is not the active theme: stay inert.
    if (!class_exists(Application::class, false)) {
        return;
    }

    try {
        $bfformsRequire('/vendor/autoload.php');
        Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
    } catch (\Throwable $e) {
        $bfformsFailed($e);
    }
});
