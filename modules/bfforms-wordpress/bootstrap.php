<?php

declare(strict_types=1);

namespace Bfforms\WordPress;

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Builder\DefinitionStore;
use Bfforms\Builder\FormWriters;
use Bfforms\WordPress\Cf7\Cf7FormWriter;
use Bfforms\WordPress\Cf7\WpCf7FormGateway;
use Bfforms\Forward\ForwardTrust;
use Bfforms\I18n;
use Bfforms\Submit\RateLimiter;
use Bfforms\WordPress\Cf7\Cf7Adapter;
use Bfforms\WordPress\Definitions\AdminPage;
use Bfforms\WordPress\Definitions\WpDefinitionStore;
use Bfforms\WordPress\Cf7\WpCf7Source;
use Bfforms\WordPress\Fluent\FluentAdapter;
use Bfforms\WordPress\Fluent\FluentFormWriter;
use Bfforms\WordPress\Fluent\WpFluentFormGateway;
use Bfforms\WordPress\Fluent\WpFluentSource;
use Bfforms\WordPress\Gf\GfAdapter;
use Bfforms\WordPress\Gf\GfFormWriter;
use Bfforms\WordPress\Gf\WpGfFormGateway;
use Bfforms\WordPress\Gf\WpGfSource;
use Bfforms\WordPress\Wpforms\WpformsAdapter;
use Bfforms\WordPress\Wpforms\WpformsFormWriter;
use Bfforms\WordPress\Wpforms\WpWpformsFormGateway;
use Bfforms\WordPress\Wpforms\WpWpformsSource;

defined('ABSPATH') || defined('_JEXEC') || exit();

// Only on WordPress: the Joomla plugin never ships this module, but guard anyway.
if (!function_exists('add_action')) {
    return [];
}

// Asked when a text is needed: multilingual plugins know the page's language only after YOOtheme has started.
I18n::follow(determine_locale(...));
I18n::followAdmin(get_user_locale(...));
I18n::addDirectory(WP_LANG_DIR . '/yoolab-bridged-forms-for-yootheme-pro');

return [
    'actions' => [
        // Shared form definitions (spec §7.1).
        'init' => [WpDefinitionStore::class => ['@register', 5]],
        'admin_menu' => [AdminPage::class => '@register'],
        'admin_init' => [Privacy::class => 'register'],
    ],

    'services' => [
        WpDefinitionStore::class => fn(): WpDefinitionStore => new WpDefinitionStore(),
        AdminPage::class => fn(WpDefinitionStore $store, FormWriters $writers): AdminPage => new AdminPage($store, $writers),
    ],

    'extend' => [
        AdapterRegistry::class => function (AdapterRegistry $registry): void {
            $registry->add(new Cf7Adapter(new WpCf7Source()));
            $registry->add(new GfAdapter(new WpGfSource()));
            $registry->add(new WpformsAdapter(new WpWpformsSource()));
            $registry->add(new FluentAdapter(new WpFluentSource()));
        },
        // Replaces the core's no-op limiter (extenders may swap a not-yet-resolved service).
        RateLimiter::class => fn(): RateLimiter => new TransientRateLimiter(),
        // Static export (forward mode): the exporter connector's secret, when it is installed.
        ForwardTrust::class => fn(): ForwardTrust => new ConnectorForwardTrust(),
        // Builder-first forms: stored in Gravity Forms, Contact Form 7, WPForms or Fluent Forms, one plugin per form.
        FormWriters::class => fn(): FormWriters => new FormWriters(
            new GfFormWriter(new WpGfFormGateway()),
            new Cf7FormWriter(new WpCf7FormGateway()),
            new WpformsFormWriter(new WpWpformsFormGateway()),
            new FluentFormWriter(new WpFluentFormGateway()),
        ),
        // The same instance as WpDefinitionStore, so per-request lookups are shared with the admin
        // page (an extender's first argument is the service it replaces, not a dependency).
        DefinitionStore::class => fn(): DefinitionStore => \YOOtheme\app(WpDefinitionStore::class),
    ],
];
