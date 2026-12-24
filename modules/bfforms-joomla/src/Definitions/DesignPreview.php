<?php

declare(strict_types=1);

namespace Bfforms\Joomla\Definitions;

use Bfforms\Builder\DefinitionStore;
use Joomla\CMS\Event\Module\AfterCleanModuleListEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use YOOtheme\Config;

/**
 * Page that shows one form definition alone in the customizer preview (`?bfforms_design=<id>`).
 * The definition's module has no position, so it is added to this request's module list, before
 * YOOtheme's LoadModules (-10) puts the unsaved builder content in it. Anyone else asking for the
 * URL gets the plain page: the parameter does nothing without a customizer session.
 */
final class DesignPreview
{
    /**
     * First release that takes the customizer user from its signed session token; before it the
     * browser could post any user id.
     */
    public const MIN_YOOTHEME = '5.0.60';

    /** Theme position the design shows in. */
    private const POSITION = 'top';

    private ?int $id = null;

    public function __construct(private readonly Config $config, private readonly DefinitionStore $store) {}

    /**
     * @param AfterCleanModuleListEvent $event untyped in PHP: YOOtheme's container would try to build
     *                                         a class-typed argument itself
     */
    public function modules($event): void
    {
        $id = $this->design();
        if ($id === 0) {
            return;
        }
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $module = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__modules'))
            ->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER))->loadObject();
        if ($module === null) {
            return;
        }
        // What ModuleHelper adds to the rows it loads.
        $module->position = self::POSITION;
        $module->name = 'yootheme_builder';
        $module->menuid = 0;
        $module->style = null;
        $event->updateModules([$module]);
    }

    /** The page's own content (an article, a list) stays out of the design page. */
    public function component(): void
    {
        if ($this->design() !== 0) {
            Factory::getApplication()->getDocument()->setBuffer('', ['type' => 'component']);
        }
    }

    /** Definition this request previews; 0 when none, or when the customizer user may not edit it. */
    private function design(): int
    {
        return $this->id ??= $this->authorised();
    }

    private function authorised(): int
    {
        $app = Factory::getApplication();
        $id = $app->isClient('site') ? (int) $app->getInput()->getInt(JoomlaDefinitionStore::PARAM, 0) : 0;
        if ($id <= 0 || version_compare((string) $this->config->get('theme.version'), self::MIN_YOOTHEME, '<')) {
            return 0;
        }
        // Set from the signed token only; the page itself runs as the visitor. `req.customizer.admin`
        // is posted by the browser: never use it to decide access.
        $userId = (int) $this->config->get('req.customizer.user_id');
        if ($userId <= 0 || $this->store->layout((string) $id) === null) {
            return 0;
        }
        $user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userId);

        return !$user->block && $user->authorise('core.edit', "com_modules.module.{$id}") ? $id : 0;
    }
}
