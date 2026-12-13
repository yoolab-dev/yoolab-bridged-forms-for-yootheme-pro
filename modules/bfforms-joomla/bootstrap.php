<?php

declare(strict_types=1);

namespace Bfforms\Joomla;

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Forward\ForwardTrust;
use Bfforms\Joomla\ConvertForms\ConvertFormsAdapter;
use Bfforms\Joomla\ConvertForms\JoomlaConvertFormsSource;
use Bfforms\Submit\RateLimiter;

defined('ABSPATH') || defined('_JEXEC') || exit();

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
        // Static export: trust the Worker's forward secret as stored by the exporter connector.
        ForwardTrust::class => fn(): ForwardTrust => ConnectorForwardTrust::fromJoomla(),
    ],
];
