<?php

declare(strict_types=1);

namespace Bfforms\Joomla;

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Builder\DefinitionStore;
use Bfforms\Builder\FormWriters;
use Bfforms\Forward\ForwardTrust;
use Bfforms\I18n;
use Bfforms\Joomla\ConvertForms\ConvertFormsAdapter;
use Bfforms\Joomla\ConvertForms\ConvertFormsFormWriter;
use Bfforms\Joomla\ConvertForms\JoomlaConvertFormsFormGateway;
use Bfforms\Joomla\ConvertForms\JoomlaConvertFormsSource;
use Bfforms\Joomla\Definitions\AdminScreen;
use Bfforms\Joomla\Definitions\DesignPreview;
use Bfforms\Joomla\Definitions\JoomlaDefinitionStore;
use Bfforms\Submit\RateLimiter;
use Bfforms\Value;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;
use YOOtheme\Config;

defined('ABSPATH') || defined('_JEXEC') || exit();

// Only on Joomla: the WordPress plugin never ships this module, but guard anyway.
if (!defined('_JEXEC')) {
    return [];
}

// The customizer and the admin screen are in the administrator's language; the preview is a page of the site, which only
// knows whose customizer it belongs to.
I18n::followAdmin(static function (): string {
    $app = Factory::getApplication();
    if (!$app->isClient('site')) {
        return $app->getLanguage()->getTag();
    }
    // Joomla's container promises nothing about what it returns.
    $users = Factory::getContainer()->get(UserFactoryInterface::class);
    $user = $users instanceof UserFactoryInterface ? $users->loadUserById(Value::int(\YOOtheme\app(Config::class)->get('req.customizer.user_id'))) : null;

    return Value::text($user?->getParam('admin_language')) ?: Value::text(ComponentHelper::getParams('com_languages')->get('administrator'));
});
I18n::addDirectory(JPATH_ROOT . '/media/bfforms/languages');

return [
    'actions' => [
        // Before YOOtheme's LoadModules (-10), which puts the unsaved builder content in the module.
        'onAfterCleanModuleList' => [DesignPreview::class => ['@modules', 0]],
        'onAfterDispatch' => [DesignPreview::class => '@component'],
    ],

    'services' => [
        JoomlaDefinitionStore::class => fn(): JoomlaDefinitionStore => new JoomlaDefinitionStore(),
        DesignPreview::class => fn(Config $config, JoomlaDefinitionStore $store): DesignPreview => new DesignPreview($config, $store),
        AdminScreen::class => fn(JoomlaDefinitionStore $store, FormWriters $writers): AdminScreen => new AdminScreen($store, $writers),
    ],

    'extend' => [
        AdapterRegistry::class => function (AdapterRegistry $registry): void {
            $registry->add(new ConvertFormsAdapter(new JoomlaConvertFormsSource()));
        },
        // Replaces the core's no-op limiter.
        RateLimiter::class => fn(): RateLimiter => new TableRateLimiter(),
        // Static export: trust the Worker's forward secret as stored by the exporter connector.
        ForwardTrust::class => fn(): ForwardTrust => ConnectorForwardTrust::fromJoomla(),
        // Builder-first forms: designed in a builder module, stored in Convert Forms.
        FormWriters::class => fn(): FormWriters => new FormWriters(new ConvertFormsFormWriter(new JoomlaConvertFormsFormGateway(new JoomlaConvertFormsSource()))),
        DefinitionStore::class => fn(): DefinitionStore => \YOOtheme\app(JoomlaDefinitionStore::class),
    ],
];
