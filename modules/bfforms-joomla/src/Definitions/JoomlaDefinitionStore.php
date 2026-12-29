<?php

declare(strict_types=1);

namespace Bfforms\Joomla\Definitions;

use Bfforms\Value;
use Bfforms\Builder\Canvas;
use Bfforms\Builder\DefinitionStore;
use Bfforms\Builder\FormWriters;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Module;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Shared form definitions on Joomla (spec J-D1): one YOOtheme builder module per form, unpublished
 * and without a position, so it never shows by itself. `#__bfforms_definitions` tells our modules
 * from the site's own. The customizer edits it in its Modules panel; DesignPreview shows it alone.
 */
final class JoomlaDefinitionStore implements DefinitionStore
{
    /** Query parameter of the page that previews one definition (DesignPreview). */
    public const PARAM = 'bfforms_design';

    private const MODULE = 'mod_yootheme_builder';

    /** `#__modules.content` is a TEXT column. */
    public const MAX_BYTES = 65535;

    /** @var array<string, array{id: string, title: string, content: string}>|null by id, newest first */
    private ?array $rows = null;

    public function place(): string
    {
        return 'Components → Bridged Forms';
    }

    public function all(): array
    {
        return array_values(array_map(static fn(array $r): array => ['id' => $r['id'], 'title' => $r['title']], $this->rows()));
    }

    public function layout(string $id): ?string
    {
        $content = $this->rows()[$id]['content'] ?? '';

        return $content !== '' ? $content : null;
    }

    public function editUrl(string $id, string $return = ''): ?string
    {
        $style = isset($this->rows()[$id]) ? self::style() : null;
        if ($style === null) {
            return null;
        }

        return self::customizer($style, Uri::root(true) . '/index.php?' . self::PARAM . '=' . $id, 'joomla-modules', $return !== '' ? $return : AdminScreen::url());
    }

    public function definitionFor(string $provider, string $formId): ?string
    {
        return $formId !== '' ? ($this->linked()[FormWriters::ref($provider, $formId)] ?? null) : null;
    }

    public function importUrl(string $provider, string $formId): ?string
    {
        // Imported from the admin screen only.
        return null;
    }

    /** @return array<string, string> plugin form ref (FormWriters::ref) => definition id; the newest wins */
    public function linked(): array
    {
        $out = [];
        foreach (array_reverse($this->rows(), true) as $row) {
            $ref = self::refOf($row['content']);
            if ($ref !== '') {
                $out[$ref] = $row['id'];
            }
        }

        return $out;
    }

    /**
     * Articles and builder modules that place each definition (layouts saved as YOOtheme templates
     * or in the library are not searched).
     *
     * @return array<string, list<array{title: string, url: string}>> definition id => places
     */
    public function placements(): array
    {
        $db = self::db();
        $like = ' LIKE ' . $db->quote('%"type":"' . Canvas::REF . '"%');
        $admin = Uri::root(true) . '/administrator/index.php?option=';
        $out = [];
        foreach ([
            ['#__content', $db->quoteName('fulltext'), 'state', $admin . 'com_content&task=article.edit&id='],
            ['#__modules', $db->quoteName('content'), 'published', $admin . 'com_modules&task=module.edit&id='],
        ] as [$table, $column, $state, $url]) {
            $query = $db->getQuery(true)->select([$db->quoteName('id'), $db->quoteName('title'), $column . ' AS ' . $db->quoteName('layout')])
                ->from($db->quoteName($table))->where($column . $like)->where($db->quoteName($state) . ' <> -2');
            foreach ((array) $db->setQuery($query)->loadAssocList() as $row) {
                // An article keeps its layout in a comment, a module stores it as it is.
                $layout = preg_match('/\{.*\}/s', Value::text($row['layout']), $m) ? json_decode($m[0]) : null;
                foreach (is_object($layout) ? array_unique(Canvas::references($layout)) : [] as $definition) {
                    $out[$definition][] = ['title' => Value::text($row['title']), 'url' => $url . Value::text($row['id'])];
                }
            }
        }

        return $out;
    }

    /** Creates a definition with an empty Form canvas named like the form. */
    public function create(string $title, string $provider = ''): string
    {
        return $this->insert($title, Canvas::starter($title, $provider));
    }

    /**
     * Imports a plugin form as a definition; the layout comes from Canvas::imported.
     *
     * @param list<list<array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type?: string}>> $pages
     */
    public function import(string $title, string $provider, string $formId, array $pages, string $formKey): string
    {
        return $this->insert($title, Canvas::imported($title, $provider, $formId, $pages, $formKey));
    }

    /** Removes a definition just created, when its import is refused. */
    public function delete(string $id): void
    {
        $db = self::db();
        $key = (int) $id;
        (new Module($db))->delete($key);
        $db->setQuery($db->getQuery(true)->delete($db->quoteName('#__bfforms_definitions'))
            ->where($db->quoteName('id') . ' = :id')->bind(':id', $key, ParameterType::INTEGER))->execute();
        $this->rows = null;
    }

    /**
     * Builder module content: a fragment holding the rows. Canvas gives a page layout, whose
     * section a module cannot hold.
     */
    public static function moduleContent(string $page): string
    {
        $layout = preg_match('/<!--\s*(\{.*\})\s*-->/s', $page, $m) ? json_decode($m[1]) : null;
        $section = array_values(Value::maps(Value::map($layout)['children'] ?? []))[0] ?? [];
        $rows = $section['children'] ?? [];

        return (string) json_encode(['type' => 'fragment', 'children' => $rows], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Plugin form ref of the Form canvas in a stored layout ('' when none). */
    public static function refOf(string $content): string
    {
        $props = Canvas::settings(json_decode($content));
        $formId = Value::text($props['form_id'] ?? '');
        $provider = Value::text($props['synced_provider'] ?? '');

        return $formId !== '' && $provider !== '' ? FormWriters::ref($provider, $formId) : '';
    }

    private function insert(string $title, string $page): string
    {
        $content = self::moduleContent($page);
        if (strlen($content) > self::MAX_BYTES) {
            throw new \RuntimeException('bfforms: this form is too large for a Joomla module (64 KB, about 75 fields)');
        }
        $db = self::db();
        $module = new Module($db);
        $saved = $module->save([
            // The column holds 100 characters.
            'title' => mb_substr($title, 0, 100),
            'module' => self::MODULE,
            'content' => $content,
            'position' => '',
            'published' => 0,
            'client_id' => 0,
            'access' => 1,
            'showtitle' => 0,
            'language' => '*',
            'note' => 'Bridged Forms',
            'params' => '{}',
        ]);
        if (!$saved || !$module->id) {
            throw new \RuntimeException('bfforms: could not create the form design: ' . $module->getError());
        }
        $row = (object) ['id' => $module->id];
        $db->insertObject('#__bfforms_definitions', $row);
        $this->rows = null;

        return (string) $module->id;
    }

    /** @return array<string, array{id: string, title: string, content: string}> */
    private function rows(): array
    {
        if ($this->rows === null) {
            $db = self::db();
            $query = $db->getQuery(true)
                ->select([$db->quoteName('m.id'), $db->quoteName('m.title'), $db->quoteName('m.content')])
                ->from($db->quoteName('#__bfforms_definitions', 'd'))
                ->join('INNER', $db->quoteName('#__modules', 'm'), $db->quoteName('m.id') . ' = ' . $db->quoteName('d.id'))
                ->where($db->quoteName('m.module') . ' = ' . $db->quote(self::MODULE))
                ->where($db->quoteName('m.published') . ' <> -2')
                ->order($db->quoteName('m.id') . ' DESC');
            $this->rows = [];
            foreach ((array) $db->setQuery($query)->loadAssocList() as $r) {
                $this->rows[Value::text($r['id'])] = ['id' => Value::text($r['id']), 'title' => Value::text($r['title']), 'content' => Value::text($r['content'])];
            }
        }

        return $this->rows;
    }

    /** Site template style YOOtheme Pro runs on (the default one first), or null. */
    private static function style(): ?int
    {
        $db = self::db();
        $id = $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('params') . ' LIKE ' . $db->quote('%yootheme%'))
            ->order($db->quoteName('home') . ' DESC, ' . $db->quoteName('id')))->loadResult();

        return $id !== null ? Value::int($id) : null;
    }

    private static function customizer(int $style, string $site, string $section, string $return): string
    {
        return Uri::root(true) . '/administrator/index.php?' . http_build_query([
            'option' => 'com_ajax', 'templateStyle' => $style, 'p' => 'customizer', 'format' => 'html',
            'site' => $site, 'section' => $section, 'return' => $return,
        ]);
    }

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
