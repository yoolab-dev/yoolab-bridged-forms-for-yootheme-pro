<?php
/**
 * Plugin Name: Yoolab Bridged Forms for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-bridged-forms-for-yootheme-pro
 * Description: Design forms in the YOOtheme Pro builder; an existing form plugin (Contact Form 7, …) keeps processing them.
 * Version: {{VERSION}}
 * Author: Lucas C.S.
 * Author URI: https://github.com/lucascouts
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-bridged-forms-for-yootheme-pro
 * Requires at least: 6.4
 * Requires PHP: 8.3
 * Update URI: https://github.com/yoolab-dev/yoolab-bridged-forms-for-yootheme-pro
 */

defined('ABSPATH') || exit();

use Bfforms\WordPress\OlderCopy;
use YOOtheme\Application;

// Up to 0.5.0 the plugin lived in the folder "bfforms", so WordPress lists both. This copy waits until
// the older one is deactivated, and says so.
require_once __DIR__ . '/modules/bfforms-wordpress/src/OlderCopy.php';

if (OlderCopy::isActive()) {
    add_action('admin_notices', [OlderCopy::class, 'notice']);
    add_action('network_admin_notices', [OlderCopy::class, 'notice']);

    return;
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert.
    if (!class_exists(Application::class, false)) {
        return;
    }

    require __DIR__ . '/vendor/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
});
