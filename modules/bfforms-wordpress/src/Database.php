<?php

declare(strict_types=1);

namespace Bfforms\WordPress;

final class Database
{
    public static function get(): \wpdb
    {
        global $wpdb;

        return $wpdb instanceof \wpdb ? $wpdb : throw new \RuntimeException('bfforms: WordPress has no database connection');
    }
}
