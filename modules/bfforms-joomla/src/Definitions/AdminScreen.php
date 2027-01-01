<?php

declare(strict_types=1);

namespace Bfforms\Joomla\Definitions;

use Bfforms\Builder\FormWriters;
use Bfforms\I18n;
use Bfforms\Log;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Event\Menu\PreprocessMenuItemsEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Menu\AdministratorMenuItem;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;

/**
 * Components → Bridged Forms: the shared form definitions. Lists each design with its Convert
 * Forms form; creates a design, or imports a form, and opens it in the builder. Served by com_ajax
 * (a plugin has no screens of its own), which checks nothing: every check is made here.
 */
final class AdminScreen
{
    private const TITLE = 'Bridged Forms';

    public function __construct(private readonly JoomlaDefinitionStore $store, private readonly FormWriters $writers) {}

    public static function url(): string
    {
        return Uri::root(true) . '/administrator/index.php?option=com_ajax&plugin=bfforms&group=system&format=html';
    }

    /** Screen HTML; a POST ends in a redirect. */
    public function handle(): string
    {
        $app = Factory::getApplication();
        // A web request: Factory promises less, any application.
        if (!$app instanceof CMSApplication || !$app->isClient('administrator') || !self::allowed($app)) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        // Language files ship in the plugin's own folder; a site override still wins.
        $app->getLanguage()?->load('plg_system_bfforms', dirname(__DIR__, 4));
        if (strtoupper($app->getInput()->getMethod()) === 'POST') {
            if (!Session::checkToken()) {
                throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
            }
            try {
                $url = $this->post($app);
            } catch (\RuntimeException $e) {
                Log::write('warning', ['event' => 'bfforms.definition.refused', 'error' => $e->getMessage()]);
                $app->enqueueMessage(htmlspecialchars(I18n::message(str_replace('bfforms: ', '', $e->getMessage())), ENT_QUOTES, 'UTF-8'), 'error');
                $url = self::url();
            }
            $app->redirect($url);
        }
        ToolbarHelper::title(self::TITLE, 'pencil-2');

        return $this->render($app);
    }

    /**
     * Admin sidebar: an entry next to Convert Forms, under Components. Static, called by the
     * plugin: YOOtheme does not start on ordinary admin pages.
     */
    public static function menu(PreprocessMenuItemsEvent $event): void
    {
        $app = Factory::getApplication();
        if ($event->getContext() !== 'com_menus.administrator.module' || !$app instanceof CMSApplication || !$app->isClient('administrator') || !self::allowed($app)) {
            return;
        }
        foreach ($event->getItems() as $item) {
            $parent = $item->getParent();
            // The Components level is the only one filled automatically ("container").
            if ($item->link === 'index.php?option=com_convertforms' && $parent instanceof AdministratorMenuItem && $parent->type === 'container') {
                // Added to the tree, not to the event's list: the menu would check com_ajax's
                // permissions, which only administrators have; allowed() decided already.
                $parent->addChild(new AdministratorMenuItem([
                    'title' => self::TITLE, 'text' => self::TITLE, 'type' => 'url', 'link' => self::url(),
                    'element' => '', 'class' => '', 'icon' => '', 'scope' => 'default',
                ]));

                return;
            }
        }
    }

    /** What the customizer itself asks for. */
    private static function allowed(CMSApplication $app): bool
    {
        return (bool) $app->getIdentity()?->authorise('core.edit', 'com_templates');
    }

    /** @return string URL to go to */
    private function post(CMSApplication $app): string
    {
        if (!$app->getIdentity()?->authorise('core.create', 'com_modules')) {
            throw new \RuntimeException('bfforms: you are not allowed to create modules, where form designs are stored');
        }
        $input = $app->getInput();
        $ref = (string) $input->getString('bfforms_import', '');
        if ($ref !== '') {
            return $this->open($this->import($ref));
        }
        $title = trim((string) $input->getString('bfforms_title', ''));
        $provider = $this->writers->active() !== [] ? $this->writers->active()[0]->provider() : '';
        $id = $this->store->create($title !== '' ? $title : self::t('UNTITLED'), $provider);
        Log::write('info', ['event' => 'bfforms.definition.created', 'definition' => $id, 'provider' => $provider]);

        return $this->open($id);
    }

    /** @param string $ref FormWriters::ref() of the plugin form */
    private function import(string $ref): string
    {
        [$provider, $formId] = FormWriters::parseRef($ref);
        $linked = $this->store->definitionFor($provider, $formId);
        if ($linked !== null) {
            // Already designed in the builder: open that design instead of a second one.
            return $linked;
        }
        $writer = $this->writers->get($provider);
        $form = ctype_digit($formId) ? $writer->describe($formId) : null;
        if ($form === null) {
            throw new \RuntimeException('bfforms: this form does not exist');
        }
        // Created first, so a failed insert never leaves the form owned by a key no layout holds;
        // a refused claim removes it again.
        $formKey = bin2hex(random_bytes(8));
        $id = $this->store->import($form['title'] !== '' ? $form['title'] : Text::sprintf('PLG_SYSTEM_BFFORMS_FORM_ID', $formId), $provider, $formId, $form['pages'], $formKey);
        try {
            $writer->claim($formId, $formKey);
        } catch (\RuntimeException $e) {
            $this->store->delete($id);
            throw $e;
        }
        Log::write('info', ['event' => 'bfforms.definition.imported', 'definition' => $id, 'provider' => $provider, 'form_id' => $formId,
            'fields' => array_sum(array_map('count', $form['pages']))]);

        return $id;
    }

    private function open(string $id): string
    {
        return $this->store->editUrl($id) ?? throw new \RuntimeException('bfforms: YOOtheme Pro is not the template of any site style');
    }

    private function render(CMSApplication $app): string
    {
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $token = '<input type="hidden" name="' . $e(Session::getFormToken()) . '" value="1">';
        $action = $e(self::url());
        $active = $this->writers->active();
        $linked = $this->store->linked();

        $html = '<div class="card"><div class="card-body"><p>' . self::t('INTRO') . '</p>';
        if ($active === []) {
            $html .= '<div class="alert alert-warning">' . $e(self::t('NO_CONVERT_FORMS')) . '</div>';
        }
        if ($app->getIdentity()?->authorise('core.create', 'com_modules')) {
            $html .= '<form method="post" action="' . $action . '" class="d-flex gap-2 mb-3">' . $token
                . '<label for="bfforms-title" class="visually-hidden">' . $e(self::t('FORM_NAME')) . '</label>'
                . '<input id="bfforms-title" type="text" name="bfforms_title" maxlength="100" class="form-control w-auto" placeholder="' . $e(self::t('FORM_NAME')) . '" required>'
                . '<button type="submit" class="btn btn-primary">' . $e(self::t('NEW_FORM')) . '</button></form>';
            $options = '';
            foreach ($active as $writer) {
                foreach ($writer->forms() as $f) {
                    $ref = FormWriters::ref($writer->provider(), $f['id']);
                    $options .= isset($linked[$ref]) ? '' : '<option value="' . $e($ref) . '">' . $e("{$f['title']} (#{$f['id']})") . '</option>';
                }
            }
            if ($options !== '') {
                $html .= '<form method="post" action="' . $action . '" class="d-flex gap-2 mb-3 align-items-center">' . $token
                    . '<label for="bfforms-import">' . $e(self::t('IMPORT_LABEL')) . '</label>'
                    . '<select id="bfforms-import" name="bfforms_import" class="form-select w-auto">' . $options . '</select>'
                    . '<button type="submit" class="btn btn-secondary">' . $e(self::t('IMPORT')) . '</button></form>';
            }
        }

        $all = $this->store->all();
        if ($all === []) {
            return $html . '<p>' . $e(self::t('NONE')) . '</p></div></div>';
        }
        $refs = array_flip($linked);
        $placements = $this->store->placements();
        $html .= '<table class="table"><thead><tr><th scope="col">' . $e(self::t('COL_FORM')) . '</th><th scope="col">Convert Forms</th><th scope="col">' . $e(self::t('COL_PLACED')) . '</th><th scope="col"></th></tr></thead><tbody>';
        foreach ($all as ['id' => $id, 'title' => $title]) {
            $form = '<em>' . $e(self::t('PENDING')) . '</em>';
            if (isset($refs[$id])) {
                [$provider, $formId] = FormWriters::parseRef($refs[$id]);
                $writer = $this->writers->get($provider);
                $form = '<a href="' . $e($writer->editUrl($formId)) . '">#' . $e($formId) . '</a> · <a href="' . $e($writer->entriesUrl($formId)) . '">' . $e(self::t('SUBMISSIONS')) . '</a>';
            }
            $places = implode(', ', array_map(static fn(array $p): string => '<a href="' . $e($p['url']) . '">' . $e($p['title']) . '</a>', $placements[$id] ?? []));
            $edit = $this->store->editUrl($id);
            $html .= '<tr><th scope="row">' . $e($title) . '</th><td>' . $form . '</td><td>' . ($places !== '' ? $places : '—') . '</td><td>'
                . ($edit !== null ? '<a class="btn btn-sm btn-secondary" href="' . $e($edit) . '">' . $e(self::t('EDIT')) . '</a>' : '') . '</td></tr>';
        }

        return $html . '</tbody></table></div></div>';
    }

    /** Text of `language/en-GB/plg_system_bfforms.ini`. */
    private static function t(string $key): string
    {
        return Text::_('PLG_SYSTEM_BFFORMS_' . $key);
    }
}
