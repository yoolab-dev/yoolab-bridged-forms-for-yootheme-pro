<?php

declare(strict_types=1);

namespace Bfforms\Joomla\Definitions;

use Bfforms\Joomla\Db;
use Bfforms\Value;
use Bfforms\Builder\DefinitionStore;
use Bfforms\Guard;
use Bfforms\I18n;
use Joomla\CMS\Event\Module\AfterCleanModuleListEvent;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;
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
        // Closed by default: without a design() the page stays the ordinary one.
        Guard::run('preview', fn() => $this->showDesign($event));
    }

    /** @param AfterCleanModuleListEvent $event */
    private function showDesign($event): void
    {
        $id = $this->design();
        if ($id === 0) {
            return;
        }
        $db = Db::get();
        $module = $db->setQuery(Db::query($db)->select('*')->from(Db::name($db, '#__modules'))
            ->where(Db::name($db, 'id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER))->loadObject();
        if (!$module instanceof \stdClass) {
            return;
        }
        // What ModuleHelper adds to the rows it loads.
        $module->position = self::POSITION;
        $module->name = 'yootheme_builder';
        $module->menuid = 0;
        $module->style = null;
        $event->updateModules([$module]);
    }

    /**
     * The page's own content (an article, a list) stays out of the design page; a size warning
     * takes its place when the design nears what a module can hold.
     */
    public function component(): void
    {
        Guard::run('preview', function (): void {
            $app = Factory::getApplication();
            // A web request: Factory promises less, any application.
            if ($app instanceof CMSApplication && $this->design() !== 0) {
                $app->getDocument()?->setBuffer(self::sizeWarning($this->bytes()), ['type' => 'component']);
            }
        });
    }

    /** Alert for a design of $bytes ('' while there is room): a save over the limit fails. */
    public static function sizeWarning(int $bytes): string
    {
        $percent = (int) ceil($bytes * 100 / JoomlaDefinitionStore::MAX_BYTES);
        if ($percent < 80) {
            return '';
        }

        return '<div class="uk-alert uk-alert-' . ($percent > 100 ? 'danger' : 'warning') . ' uk-position-fixed uk-position-bottom uk-margin-remove" style="z-index:1000">'
            . htmlspecialchars($percent > 100
                ? I18n::admin('This form uses %percent%% of what a Joomla module can store (64 KB). It cannot be saved: remove some fields or elements.', ['%percent%' => $percent])
                : I18n::admin('This form uses %percent%% of what a Joomla module can store (64 KB). Split it into two forms before it gets full: a larger one cannot be saved.', ['%percent%' => $percent]), ENT_QUOTES, 'UTF-8') . '</div>';
    }

    /** Size of the design as it would be saved: the unsaved content in the builder, else the stored one. */
    private function bytes(): int
    {
        $module = $this->config->get('req.customizer.module');
        $content = is_array($module) && Value::int($module['id'] ?? 0) === $this->design() ? ($module['content'] ?? null) : null;
        if (is_array($content)) {
            $content = json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return strlen(is_string($content) ? $content : (string) $this->store->layout((string) $this->design()));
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
        if ($id <= 0 || version_compare(Value::text($this->config->get('theme.version')), self::MIN_YOOTHEME, '<')) {
            return 0;
        }
        // Set from the signed token only; the page itself runs as the visitor. `req.customizer.admin`
        // is posted by the browser: never use it to decide access.
        $userId = Value::int($this->config->get('req.customizer.user_id'));
        if ($userId <= 0 || $this->store->layout((string) $id) === null) {
            return 0;
        }
        // Joomla's container promises nothing about what it returns: without its user factory nobody previews.
        $users = Factory::getContainer()->get(UserFactoryInterface::class);
        if (!$users instanceof UserFactoryInterface) {
            return 0;
        }
        $user = $users->loadUserById($userId);

        return !$user->block && $user->authorise('core.edit', "com_modules.module.{$id}") ? $id : 0;
    }
}
