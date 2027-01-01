<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Fluent;

use Bfforms\Value;
use FluentForm\App\Helpers\Helper;
use FluentForm\App\Models\Form;
use FluentForm\App\Models\Submission;
use FluentForm\App\Modules\Form\HoneyPot;
use FluentForm\App\Modules\Form\TokenBasedSpamProtection;
use FluentForm\App\Services\Form\SubmissionHandlerService;
use FluentForm\Framework\Validator\ValidationException;

/**
 * FluentSource on a live WordPress with Fluent Forms active. Read from Fluent Forms 7.0.1.
 */
final class WpFluentSource implements FluentSource
{
    /** Action of Fluent Forms' own nonce. */
    private const NONCE_ACTION = 'fluentform-submit-form';

    public function version(): ?string
    {
        return defined('FLUENTFORM_VERSION') && function_exists('wpFluentForm') ? Value::text(constant('FLUENTFORM_VERSION')) : null;
    }

    public function forms(): array
    {
        $out = [];
        // Its API (fluentFormApi('forms')) gives ten at a time, and only those the current user may manage.
        foreach (Form::where('status', 'published')->orderBy('id', 'ASC')->get() as $form) {
            $out[] = ['id' => Value::text($form->id), 'title' => Value::text($form->title)];
        }

        return $out;
    }

    public function form(string $formId): ?array
    {
        $form = ctype_digit($formId) ? Form::find((int) $formId) : null;
        if (!$form instanceof Form || $form->status !== 'published') {
            return null;
        }
        $stored = json_decode(Value::text($form->form_fields), true);

        return [
            'title' => Value::text($form->title),
            'fields' => array_values(Value::maps(Value::map($stored)['fields'] ?? [])),
            'payment' => Value::int($form->has_payment) === 1,
            'conversational' => (bool) Helper::isConversionForm((int) $formId),
        ];
    }

    public function html(string $formId): ?string
    {
        return $this->form($formId) !== null ? do_shortcode(sprintf('[fluentform id="%d"]', (int) $formId)) : null;
    }

    /** The same questions FormValidationService::validateTurnstile() asks before it checks an answer. */
    public function turnstile(string $formId): ?string
    {
        $form = $this->form($formId);
        $misc = Value::map(Value::map(get_option('_fluentform_global_form_settings'))['misc'] ?? []);
        $everywhere = !empty($misc['autoload_captcha']);
        if ($form === null || Helper::isCaptchaTypeSwitchedOff('turnstile') || ($everywhere && Value::text($misc['captcha_type'] ?? '') !== 'turnstile')) {
            return null;
        }
        $inForm = array_filter(FluentForm::flat($form['fields']), static fn(array $f): bool => FluentForm::element($f) === 'turnstile') !== [];
        if (!$inForm && !apply_filters('fluentform/has_turnstile', false)) {
            return null;
        }
        $siteKey = Value::text(Value::map(get_option('_fluentform_turnstile_details'))['siteKey'] ?? '');

        return $siteKey !== '' ? $siteKey : null;
    }

    public function hiddenFields(string $formId): array
    {
        // Off unless the site asks for it: a page cache would keep one visitor's nonce for everyone.
        return apply_filters('fluentform/nonce_verify', false, (int) $formId) ? [FluentAdapter::NONCE_FIELD => wp_create_nonce(self::NONCE_ACTION)] : [];
    }

    public function submit(string $formId, array $data, array $tokens, string $clientIp): ?array
    {
        if ($this->form($formId) === null) {
            return null;
        }
        $id = (int) $formId;
        $nonce = $tokens[FluentAdapter::NONCE_FIELD] ?? '';
        // Two checks look for inputs that only Fluent Forms' own markup and script put into a form, and end PHP when they
        // are missing. Ours ran before: signed binding, honeypot, minimum fill time, rate limit. So both get what they
        // look for, from Fluent Forms itself, as its conversational forms do.
        $data += (new HoneyPot(wpFluentForm()))->getConversationalHoneypotInput($id)
            + TokenBasedSpamProtection::getConversationalTokenInput($id)
            + self::page()
            + array_intersect_key($tokens, array_flip(FluentAdapter::CAPTCHA_KEYS))
            + ($nonce !== '' ? ["_fluentform_{$id}_fluentformnonce" => $nonce] : []);

        // Five submissions in 30 seconds from one address are its limit, and it stores the address with the entry.
        // Behind a proxy or the static exporter the connection's address is everybody's: give it the visitor's.
        $remote = Value::text($_SERVER['REMOTE_ADDR'] ?? '');
        $address = static fn(mixed $ip, mixed $anonymize = false): string => $anonymize ? wp_privacy_anonymize_ip($clientIp) : $clientIp;
        $replace = $clientIp !== '' && $clientIp !== $remote;
        if ($replace) {
            // Fluent Forms 7.0 asks without its prefix; the prefixed name is what its other hooks have.
            add_filter('user_ip', $address, 10, 2);
            add_filter('fluentform/user_ip', $address, 10, 2);
        }
        try {
            $answer = Value::map((new SubmissionHandlerService())->handleSubmission($data, $id));
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $errors = is_array($errors) && array_key_exists('errors', $errors) ? $errors['errors'] : $errors;

            // '' is no field's name: a message about the form.
            return ['errors' => is_array($errors) && $errors !== [] ? $errors : ['' => Value::text($errors, $e->getMessage())], 'limited' => $e->getCode() === 429, 'message' => '', 'spam' => false];
        } finally {
            if ($replace) {
                remove_filter('user_ip', $address, 10);
                remove_filter('fluentform/user_ip', $address, 10);
            }
        }

        return [
            'errors' => [],
            'limited' => false,
            'message' => Value::text(Value::map($answer['result'] ?? [])['message'] ?? ''),
            'spam' => !empty($answer['skip_success_event']) || self::filedAsSpam(Value::int($answer['insert_id'] ?? 0)),
        ];
    }

    private static function filedAsSpam(int $entryId): bool
    {
        $entry = $entryId > 0 ? Submission::find($entryId) : null;

        return $entry instanceof Submission && $entry->status === 'spam';
    }

    /**
     * The page the form was sent from, under the names of Fluent Forms' own hidden inputs: it stores the address with the
     * entry, and its standard mail links to the page.
     *
     * @return array<string, string>
     */
    private static function page(): array
    {
        $referer = wp_get_raw_referer();
        $site = site_url();
        if (!is_string($referer) || !str_starts_with($referer, $site . '/')) {
            return [];
        }
        $post = url_to_postid($referer);

        return ['_wp_http_referer' => substr($referer, strlen($site))] + ($post > 0 ? ['__fluent_form_embded_post_id' => (string) $post] : []);
    }
}
