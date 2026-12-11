<?php

declare(strict_types=1);

namespace Bfforms\Joomla\ConvertForms;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;

/**
 * ConvertFormsSource on a live Joomla with Convert Forms active. Read from Convert Forms 5.2.7
 * (site/controllers/submit.php is the code path mirrored here, minus its JSON output).
 */
final class JoomlaConvertFormsSource implements ConvertFormsSource
{
    /** Name of the honeypot input this source declares to Convert Forms' honeypot v2 rule. */
    private const HONEYPOT = 'bf_cf_hp';

    public function active(): bool
    {
        if (!ComponentHelper::isEnabled('com_convertforms')) {
            return false;
        }
        $autoload = self::adminPath() . 'autoload.php';
        if (!class_exists(\ConvertForms\Form::class) && is_file($autoload)) {
            require_once $autoload;
        }

        return class_exists(\ConvertForms\Form::class);
    }

    public function forms(): array
    {
        if (!$this->active()) {
            return [];
        }
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select([$db->quoteName('id'), $db->quoteName('name')])
            ->from($db->quoteName('#__convertforms'))
            ->where($db->quoteName('state') . ' = 1')
            ->order($db->quoteName('id'));
        $out = [];
        foreach ((array) $db->setQuery($query)->loadAssocList() as $row) {
            $out[] = ['id' => (string) $row['id'], 'title' => (string) $row['name']];
        }

        return $out;
    }

    public function form(string $formId): ?array
    {
        if (!$this->active() || !ctype_digit($formId)) {
            return null;
        }
        $form = \ConvertForms\Form::load((int) $formId);
        if (!is_array($form) || !is_array($form['fields'] ?? null)) {
            return null;
        }
        $fields = [];
        foreach ($form['fields'] as $key => $field) {
            if (is_array($field)) {
                // Form::load() keys fields by name, falling back to the stored key.
                $fields[] = $field + ['name' => is_string($key) && !str_starts_with($key, 'fields') ? $key : ''];
            }
        }

        return [
            'title' => (string) ($form['name'] ?? ''),
            'fields' => $fields,
            'params' => is_array($form['params'] ?? null) ? $form['params'] : [],
        ];
    }

    public function html(string $formId): ?string
    {
        if ($this->form($formId) === null) {
            return null;
        }

        return (string) \ConvertForms\Helper::renderFormById((int) $formId);
    }

    public function hiddenFields(string $formId): array
    {
        return $this->csrfCheck() ? [ConvertFormsAdapter::TOKEN_FIELD => Session::getFormToken()] : [];
    }

    public function submit(string $formId, array $cf, array $tokens): ?array
    {
        if ($this->form($formId) === null) {
            return null;
        }
        \NRFramework\Functions::loadLanguage('com_convertforms');

        // Convert Forms checks Joomla's token in its own controller, which the bridge does not go
        // through: the same check, on the token the bridge printed.
        if ($this->csrfCheck() && !hash_equals(Session::getFormToken(), (string) ($tokens[ConvertFormsAdapter::TOKEN_FIELD] ?? ''))) {
            return ['ok' => false, 'error' => (string) \Joomla\CMS\Language\Text::_('JINVALID_TOKEN'), 'thrownBy' => 'csrf'];
        }

        $data = [
            'cf' => $cf + ['form_id' => $formId],
            // Honeypot v2 and time-to-submit read what Convert Forms' script adds after page load:
            // the honeypot's input name (sent empty) and the render time. The bridge's own
            // honeypot and minimum fill time already ran for this request.
            'env' => ['hp' => self::HONEYPOT, 'tts' => '0'],
            self::HONEYPOT => '',
        ];

        $admin = self::adminPath();
        BaseDatabaseModel::addIncludePath($admin . 'models');
        Table::addIncludePath($admin . 'tables');

        try {
            $model = BaseDatabaseModel::getInstance('Conversion', 'ConvertFormsModel', ['ignore_request' => true]);
            if (!is_object($model) || !method_exists($model, 'createConversion')) {
                return ['ok' => false, 'error' => 'Convert Forms is not available.', 'thrownBy' => ''];
            }
            $submission = $model->createConversion($data);
        } catch (\ConvertForms\Spam\Exception $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'thrownBy' => (string) $e->getThrownBy()];
        } catch (\Exception $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'thrownBy' => ''];
        }

        $message = '';
        $form = is_object($submission) ? (get_object_vars($submission)['form'] ?? null) : null;
        $settings = is_object($form) ? get_object_vars($form) : [];
        if (($settings['onsuccess'] ?? '') === 'msg' && is_string($settings['successmsg'] ?? null)) {
            $message = $settings['successmsg'];
            \ConvertForms\Helper::parseIfShortcode($message, $submission);
            $message = (string) \ConvertForms\SmartTags::replace($message, $submission);
        }

        return ['ok' => true, 'message' => $message];
    }

    private static function adminPath(): string
    {
        return (string) constant('JPATH_ADMINISTRATOR') . '/components/com_convertforms/';
    }

    private function csrfCheck(): bool
    {
        return (bool) \ConvertForms\Helper::getComponentParams()->get('csrf_check', false);
    }
}
