<?php

/* Loads the event probe on WordPress and makes one phrase spam. LOCAL LABS ONLY, see bootstrap.php. */

defined('ABSPATH') || exit();

add_action('after_setup_theme', static function (): void {
    if (class_exists(YOOtheme\Application::class, false)) {
        YOOtheme\Application::getInstance()->load(__DIR__ . '/event-probe/bootstrap.php');
    }
}, 20);

// "earn extra cash" is on WPForms' default keyword list; its filter runs with "store spam entries" on.
add_filter('wpforms_process_before_form_data', static function ($data) {
    $data['settings']['store_spam_entries'] = '1';
    $data['settings']['anti_spam']['filtering_store_spam'] = '1';
    $data['settings']['anti_spam']['keyword_filter']['enable'] = '1';

    return $data;
});
add_filter('gform_entry_is_spam', static fn($spam, $form, $entry) => $spam || str_contains((string) json_encode($entry), 'earn extra cash'), 10, 3);
// What Fluent Forms writes when Akismet or CleanTalk calls an entry spam and the site keeps such entries.
add_filter('fluentform/filter_insert_data', static fn(array $entry): array => str_contains((string) $entry['response'], 'earn extra cash') ? ['status' => 'spam'] + $entry : $entry);
