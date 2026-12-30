<?php

declare(strict_types=1);

namespace Bfforms\Joomla\ConvertForms;

use Bfforms\I18n;
use Bfforms\Value;
use Bfforms\Log;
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
        $query = $db->createQuery()
            ->select([$db->quoteName('id'), $db->quoteName('name')])
            ->from($db->quoteName('#__convertforms'))
            ->where($db->quoteName('state') . ' = 1')
            ->order($db->quoteName('id'));
        $out = [];
        foreach ((array) $db->setQuery($query)->loadAssocList() as $row) {
            $out[] = ['id' => Value::text($row['id']), 'title' => Value::text($row['name'])];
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
                $fields[] = Value::map($field) + ['name' => is_string($key) && !str_starts_with($key, 'fields') ? $key : ''];
            }
        }

        return [
            'title' => Value::text($form['name'] ?? ''),
            'fields' => $fields,
            'params' => Value::map($form['params'] ?? []),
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
            // First, so a field that happens to be named "form_id" cannot pick another form.
            'cf' => ['form_id' => $formId] + $cf,
            // Honeypot v2 and time-to-submit read what Convert Forms' script adds after page load:
            // the honeypot's input name (sent empty) and the render time. The bridge's own
            // honeypot and minimum fill time already ran for this request.
            'env' => ['hp' => self::HONEYPOT, 'tts' => '0'],
            self::HONEYPOT => '',
        ];

        $admin = self::adminPath();
        BaseDatabaseModel::addIncludePath($admin . 'models');
        Table::addIncludePath($admin . 'tables');

        $model = null;
        try {
            $model = BaseDatabaseModel::getInstance('Conversion', 'ConvertFormsModel', ['ignore_request' => true]);
            if (!is_object($model) || !method_exists($model, 'createConversion')) {
                return ['ok' => false, 'error' => 'Convert Forms is not available.', 'thrownBy' => ''];
            }
            $submission = $model->createConversion($data);
        } catch (\ConvertForms\Spam\Exception $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'thrownBy' => (string) $e->getThrownBy()];
        } catch (\Exception $e) {
            // Convert Forms reports a field's validation error as a plain \Exception, meant for the
            // visitor. Anything else (a database or runtime subclass, or a failed save, whose text
            // comes from the database layer) stays in the log: class and code, never the text.
            $saveError = is_object($model) && method_exists($model, 'getError') ? Value::text($model->getError()) : '';
            if (self::forVisitor($e, $saveError)) {
                return ['ok' => false, 'error' => $e->getMessage(), 'thrownBy' => ''];
            }
            Log::write('error', ['event' => 'bfforms.convertforms.internal_error', 'form' => $formId, 'exception' => $e::class,
                'code' => (int) $e->getCode(), 'at' => basename($e->getFile()) . ':' . $e->getLine()]);

            return ['ok' => false, 'error' => I18n::t('The form could not be sent. Please try again later.'), 'thrownBy' => 'internal'];
        }

        $message = '';
        $form = is_object($submission) ? (get_object_vars($submission)['form'] ?? null) : null;
        $settings = is_object($form) ? get_object_vars($form) : [];
        if (($settings['onsuccess'] ?? '') === 'msg' && is_string($settings['successmsg'] ?? null)) {
            $message = $settings['successmsg'];
            \ConvertForms\Helper::parseIfShortcode($message, $submission);
            $message = Value::text(\ConvertForms\SmartTags::replace($message, $submission));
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

    /**
     * Whether a Convert Forms exception carries a message meant for the visitor: a field's
     * validation error is a plain \Exception; a subclass (database, runtime) or the model's own
     * save error (text from the database layer) is internal.
     */
    public static function forVisitor(\Exception $e, string $saveError): bool
    {
        return $e::class === \Exception::class && ($saveError === '' || $saveError !== $e->getMessage());
    }
}
