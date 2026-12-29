<?php

declare(strict_types=1);

namespace Bfforms\Joomla\ConvertForms;

use Bfforms\Value;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** ConvertFormsFormGateway on a live Joomla. Read from Convert Forms 5.2.7 (models/form.php). */
final class JoomlaConvertFormsFormGateway implements ConvertFormsFormGateway
{
    private const PROVIDER = 'convertforms';

    /** Settings that are not Convert Forms' to default: columns of the form, or filled by us. */
    private const NOT_SETTINGS = ['id', 'state', 'name', 'fields', 'campaign', 'tasks'];

    public function __construct(private readonly ConvertFormsSource $source) {}

    public function active(): bool
    {
        return $this->source->active();
    }

    public function get(int $formId): ?array
    {
        if (!$this->active()) {
            return null;
        }
        $db = self::db();
        $provider = self::PROVIDER;
        $query = $db->getQuery(true)
            ->select([$db->quoteName('f.id'), $db->quoteName('f.name'), $db->quoteName('f.params'), $db->quoteName('o.owner')])
            ->from($db->quoteName('#__convertforms', 'f'))
            ->join('LEFT', $db->quoteName('#__bfforms_owners', 'o'), $db->quoteName('o.form_id') . ' = ' . $db->quoteName('f.id')
                . ' AND ' . $db->quoteName('o.provider') . ' = :provider')
            ->where($db->quoteName('f.id') . ' = :id')
            ->where($db->quoteName('f.state') . ' <> -2')
            ->bind(':provider', $provider)
            ->bind(':id', $formId, ParameterType::INTEGER);
        $row = $db->setQuery($query)->loadAssoc();
        if (!is_array($row)) {
            return null;
        }
        $params = json_decode(Value::text($row['params']), true);

        return ['id' => Value::int($row['id']), 'title' => Value::text($row['name']), 'params' => Value::map($params), 'owner' => Value::text($row['owner'])];
    }

    public function all(): array
    {
        if (!$this->active() || !$this->canEdit()) {
            return [];
        }
        $db = self::db();
        $query = $db->getQuery(true)
            ->select([$db->quoteName('id'), $db->quoteName('name')])
            ->from($db->quoteName('#__convertforms'))
            ->where($db->quoteName('state') . ' <> -2')
            ->order($db->quoteName('name'));

        return array_map(
            static fn(array $row): array => ['id' => Value::text($row['id']), 'title' => Value::text($row['name'])],
            (array) $db->setQuery($query)->loadAssocList(),
        );
    }

    public function save(int $formId, string $title, array $params): int
    {
        $admin = self::adminPath();
        BaseDatabaseModel::addIncludePath($admin . 'models');
        Table::addIncludePath($admin . 'tables');
        \NRFramework\Functions::loadLanguage('com_convertforms');

        $model = BaseDatabaseModel::getInstance('Form', 'ConvertFormsModel', ['ignore_request' => true]);
        if (!is_object($model) || !method_exists($model, 'save') || !method_exists($model, 'getState')) {
            throw new \RuntimeException('bfforms: Convert Forms is not available');
        }
        $data = ['id' => $formId, 'name' => $title, 'params' => (string) json_encode($params, JSON_THROW_ON_ERROR)];
        if ($formId === 0) {
            // Published: a form nobody can load would never receive a submission.
            $data['state'] = 1;
        }
        if (!$model->save($data)) {
            $error = method_exists($model, 'getError') ? trim(strip_tags(Value::text($model->getError()))) : '';
            throw new \RuntimeException('bfforms: Convert Forms refused the form' . ($error !== '' ? ': ' . $error : ''));
        }

        return $formId !== 0 ? $formId : Value::int($model->getState('form.id'));
    }

    public function claim(int $formId, string $owner): void
    {
        $db = self::db();
        $provider = self::PROVIDER;
        $db->setQuery($db->getQuery(true)->delete($db->quoteName('#__bfforms_owners'))
            ->where($db->quoteName('provider') . ' = :provider')->where($db->quoteName('form_id') . ' = :id')
            ->bind(':provider', $provider)->bind(':id', $formId, ParameterType::INTEGER))->execute();
        $row = (object) ['provider' => $provider, 'form_id' => $formId, 'owner' => $owner];
        $db->insertObject('#__bfforms_owners', $row);
    }

    public function formDefaults(): array
    {
        return self::defaults(self::adminPath() . 'models/forms/form.xml') + self::defaults(self::adminPath() . 'models/forms/form_design.xml');
    }

    public function fieldDefaults(string $type): array
    {
        return preg_match('/^[a-z]+$/', $type) ? self::defaults(self::adminPath() . "ConvertForms/xml/field/{$type}.xml") : [];
    }

    public function canCreate(): bool
    {
        return $this->can('core.create');
    }

    public function canEdit(): bool
    {
        return $this->can('core.edit');
    }

    public function adminUrl(string $query): string
    {
        return Uri::root() . 'administrator/index.php?option=com_convertforms&' . $query;
    }

    private function can(string $action): bool
    {
        // Joomla's own screens ask for the same three: open the component, its Forms, the action.
        $user = Factory::getApplication()->getIdentity();

        return $user !== null
            && $user->authorise('core.manage', 'com_convertforms')
            && $user->authorise('convertforms.forms.manage', 'com_convertforms')
            && $user->authorise($action, 'com_convertforms');
    }

    /**
     * Default values declared by one of Convert Forms' own option forms: what its editor shows, and
     * stores, before the user touches anything. Options inside a named group are left out.
     *
     * @return array<string, string>
     */
    private static function defaults(string $file): array
    {
        $xml = is_file($file) ? simplexml_load_file($file) : false;
        $out = [];
        foreach ($xml !== false ? ($xml->xpath('//field[not(ancestor::fields)]') ?: []) : [] as $field) {
            $name = (string) $field['name'];
            $value = (string) $field['checked'] === 'true' ? '1' : (string) $field['default'];
            if ($name !== '' && $value !== '' && !in_array($name, self::NOT_SETTINGS, true)) {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }

    private static function adminPath(): string
    {
        return (string) constant('JPATH_ADMINISTRATOR') . '/components/com_convertforms/';
    }
}
