<?php

declare(strict_types=1);

/* The two things WpGfSource relies on in Gravity Forms: the merge into $_POST and the unslashing read. */

if (!class_exists('GFAPI', false)) {
    final class GFAPI
    {
        /** @var array<string, mixed> what a submission found in the request */
        public static array $seen = [];

        public static bool $throw = false;

        /** @return array<string, mixed> */
        public static function get_form(int $id): array
        {
            return ['id' => $id, 'title' => 'Contact', 'is_active' => '1', 'is_trash' => '0', 'fields' => [['id' => 1, 'type' => 'text']]];
        }

        /**
         * @param array<string, mixed> $input
         * @return array<string, mixed>
         */
        public static function submit_form(int $id, array $input): array
        {
            $_POST = array_merge_recursive($_POST, $input);
            $read = $_POST;
            array_walk_recursive($read, static function (mixed &$value): void {
                $value = stripslashes((string) $value);
            });
            self::$seen = ['post' => $_POST, 'read' => $read, 'files' => $_FILES];
            if (self::$throw) {
                throw new RuntimeException('Gravity Forms failed');
            }

            return ['is_valid' => true];
        }
    }
}

if (!function_exists('gravity_form')) {
    function gravity_form(): string
    {
        return '';
    }
}

if (!function_exists('wp_json_encode')) {
    function wp_json_encode(mixed $value): string|false
    {
        return json_encode($value);
    }
}

if (!function_exists('wp_slash')) {
    function wp_slash(mixed $value): mixed
    {
        return is_array($value) ? array_map('wp_slash', $value) : (is_string($value) ? addslashes($value) : $value);
    }
}
