<?php

/*
 * Plugin Name: Local mail sink (bfforms e2e fixture)
 * Description: Test fixture only. Writes every wp_mail() to /tmp/wp-mail.jsonl instead of sending it.
 */
add_filter('pre_wp_mail', function ($null, $atts) {
    file_put_contents('/tmp/wp-mail.jsonl', json_encode($atts, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
    return true;
}, 10, 2);
