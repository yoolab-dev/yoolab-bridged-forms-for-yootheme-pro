<?php

declare(strict_types=1);

namespace Bfforms\Joomla;

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Joomla\ConvertForms\ConvertFormsAdapter;
use Bfforms\Joomla\ConvertForms\JoomlaConvertFormsSource;
use Bfforms\Submit\RateLimiter;

// Only on Joomla: the WordPress plugin never ships this module, but guard anyway.
if (!defined('_JEXEC')) {
    return [];
}

return [
    'extend' => [
        AdapterRegistry::class => function (AdapterRegistry $registry): void {
            $registry->add(new ConvertFormsAdapter(new JoomlaConvertFormsSource()));
        },
        // Replaces the core's no-op limiter.
        RateLimiter::class => fn(): RateLimiter => new CacheRateLimiter(),
        // Static export forwarding is WordPress-only in the exporter for now, so the core's
        // NoForwardTrust stays: X-Forwarded-For is never trusted on Joomla.
    ],
];
