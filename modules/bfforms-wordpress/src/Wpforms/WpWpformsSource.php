<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Wpforms;

use Bfforms\Value;

/**
 * WpformsSource on a live WordPress with WPForms (Lite or Pro) active. Read from WPForms 2.0.5.3.
 */
final class WpWpformsSource implements WpformsSource
{
    /** Where WPForms reads each provider's token (WPForms_Process::get_captcha_providers). */
    public const CAPTCHA_KEYS = [
        'turnstile' => 'cf-turnstile-response',
        'hcaptcha' => 'h-captcha-response',
        'recaptcha' => 'g-recaptcha-response',
    ];

    public function active(): bool
    {
        return function_exists('wpforms') && function_exists('wpforms_decode');
    }

    public function forms(): array
    {
        if (!$this->active()) {
            return [];
        }
        $out = [];
        foreach ((array) $this->handler()->get('', ['post_status' => 'publish', 'orderby' => 'ID', 'order' => 'ASC']) as $post) {
            if ($post instanceof \WP_Post) {
                $out[] = ['id' => (string) $post->ID, 'title' => $post->post_title];
            }
        }

        return $out;
    }

    public function form(string $formId): ?array
    {
        $data = $this->data($formId);
        if ($data === null) {
            return null;
        }
        $post = get_post((int) $formId);
        $settings = Value::map($data['settings'] ?? []);
        $fields = array_values(Value::maps($data['fields'] ?? []));
        $title = is_string($settings['form_title'] ?? null) && $settings['form_title'] !== '' ? $settings['form_title'] : ($post instanceof \WP_Post ? $post->post_title : '');

        return ['title' => $title, 'fields' => $fields, 'settings' => $settings];
    }

    /**
     * The form data as WPForms stores it (fields keyed by id), for WPForms' own APIs.
     *
     * @return array<string, mixed>|null
     */
    private function data(string $formId): ?array
    {
        if (!$this->active() || !ctype_digit($formId)) {
            return null;
        }
        $post = $this->handler()->get((int) $formId);
        if (!$post instanceof \WP_Post || $post->post_status !== 'publish') {
            return null;
        }
        $data = wpforms_decode($post->post_content);
        if (!is_array($data)) {
            return null;
        }
        $data['id'] = $formId;

        return $data;
    }

    private function handler(): \WPForms_Form_Handler
    {
        return self::obj('form', \WPForms_Form_Handler::class);
    }

    private function process(): \WPForms_Process
    {
        return self::obj('process', \WPForms_Process::class);
    }

    private function token(): \WPForms\Forms\Token
    {
        return self::obj('token', \WPForms\Forms\Token::class);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function obj(string $name, string $class): object
    {
        $obj = wpforms()->obj($name);
        if (!$obj instanceof $class) {
            throw new \RuntimeException(sprintf('WPForms service "%s" is not a %s.', $name, $class));
        }

        return $obj;
    }

    public function html(string $formId): ?string
    {
        if ($this->form($formId) === null) {
            return null;
        }
        ob_start();
        // Title and description off: the layout has its own.
        wpforms_display((int) $formId, false, false);

        return (string) ob_get_clean();
    }

    public function captcha(): ?array
    {
        if (!function_exists('wpforms_get_captcha_settings')) {
            return null;
        }
        $s = wpforms_get_captcha_settings();
        $provider = is_string($s['provider'] ?? null) ? $s['provider'] : 'none';
        if (!isset(self::CAPTCHA_KEYS[$provider]) || !is_string($s['site_key'] ?? null) || $s['site_key'] === '') {
            return null;
        }

        return ['provider' => $provider, 'siteKey' => $s['site_key']];
    }

    public function invalidSummary(): string
    {
        return __('Form has not been submitted, please see the errors below.', 'wpforms-lite');
    }

    public function confirmationClass(): string
    {
        $full = !function_exists('wpforms_setting') || Value::int(wpforms_setting('disable-css', '1')) === 1;

        return $full ? 'wpforms-confirmation-container-full' : 'wpforms-confirmation-container';
    }

    public function hiddenFields(string $formId): array
    {
        // WPForms checks its nonce for logged-in users only; printing it for guests would
        // make cached pages carry a nonce for nobody.
        return is_user_logged_in() ? [WpformsAdapter::NONCE_FIELD => wp_create_nonce('wpforms::form_' . $formId)] : [];
    }

    /**
     * Stages "modern" upload files as WPForms' asynchronous uploader leaves them: in its tmp
     * folder (index.html + .htaccess guarded), under a random name keeping the extension,
     * SVGs sanitised; the `$_POST` value lists them in the uploader's JSON shape. WPForms then
     * validates them (count, size, extension, real type, image dimensions) and moves them.
     * Only real HTTP uploads are staged (is_uploaded_file), and only after the extension passes
     * the field's own list and WordPress' type check: nothing unexpected is ever written to disk.
     *
     * @param array<string, mixed> $data the form's WPForms data
     * @param array<string, list<array{name: string, type: string, tmp_name: string, error: int, size: int}>> $modern
     * @return array{0: array<string, string>, 1: array<int, string>, 2: list<string>} $_POST values, errors by field id, staged paths
     */
    private function stageModern(string $formId, array $data, array $modern): array
    {
        $post = [];
        $errors = [];
        $paths = [];
        if ($modern === []) {
            return [$post, $errors, $paths];
        }
        $dir = wpforms_upload_dir();
        $tmpDir = rtrim($dir['path'], '/') . '/tmp';
        $tmpUrl = rtrim($dir['url'], '/') . '/tmp';
        wp_mkdir_p($tmpDir);
        wpforms_create_index_html_file($tmpDir);
        if (function_exists('wpforms_create_tmp_dir_htaccess_file')) {
            wpforms_create_tmp_dir_htaccess_file($tmpDir);
        }
        foreach ($modern as $key => $files) {
            $fieldId = (int) substr($key, strrpos($key, '_') + 1);
            $list = [];
            foreach ($files as $file) {
                if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                    $errors[$fieldId] = __('File(s) not uploaded. Remove and re-attach file(s).', 'wpforms');
                    continue;
                }
                $name = sanitize_file_name($file['name']);
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $fields = is_array($data['fields'] ?? null) ? $data['fields'] : [];
                $field = is_array($fields[$fieldId] ?? null) ? $fields[$fieldId] : [];
                $allowed = array_values(array_filter(array_map(
                    static fn(string $e): string => strtolower(trim($e, " .\t")),
                    explode(',', is_string($field['extensions'] ?? null) ? $field['extensions'] : ''),
                )));
                $real = wp_check_filetype_and_ext($file['tmp_name'], $name);
                if ($name === '' || $ext === '' || empty($real['ext']) || ($allowed !== [] && !in_array($ext, $allowed, true))) {
                    $errors[$fieldId] = __('File type is not allowed.', 'wpforms');
                    continue;
                }
                $tmpName = wp_hash(wp_rand() . microtime() . $formId . $fieldId) . '.' . $ext;
                $path = $tmpDir . '/' . $tmpName;
                if (!move_uploaded_file($file['tmp_name'], $path)) {
                    $errors[$fieldId] = __('File(s) not uploaded. Remove and re-attach file(s).', 'wpforms');
                    continue;
                }
                $paths[] = $path;
                if (function_exists('wpforms_sanitize_svg_file') && !wpforms_sanitize_svg_file($path)) {
                    $errors[$fieldId] = __('File type is not allowed.', 'wpforms');
                    continue;
                }
                $list[] = [
                    'name' => $name,
                    'file' => $tmpName,
                    'url' => $tmpUrl . '/' . $tmpName,
                    'size' => (int) filesize($path),
                    'type' => (string) (wp_check_filetype($path)['type'] ?: ''),
                    'file_user_name' => sanitize_text_field($file['name']),
                ];
            }
            if ($list !== []) {
                // WPForms reads it with wp_unslash(), like the rest of $_POST.
                $post[$key] = wp_slash((string) wp_json_encode($list));
            }
        }

        return [$post, $errors, $paths];
    }

    /** @param list<string> $paths */
    private static function unlinkAll(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_file($path)) {
                wp_delete_file($path);
            }
        }
    }

    public function submit(string $formId, array $fields, array $tokens, array $files = [], array $modern = []): ?array
    {
        $data = $this->data($formId);
        if ($data === null) {
            return null;
        }
        [$staged, $stageErrors, $tmpPaths] = $this->stageModern($formId, $data, $modern);
        // A fatal error inside WPForms skips the cleanup below: the shutdown pass still removes
        // whatever WPForms did not move out of its tmp folder.
        register_shutdown_function(static function () use ($tmpPaths): void {
            self::unlinkAll($tmpPaths);
        });
        if ($stageErrors !== []) {
            self::unlinkAll($tmpPaths);

            return ['errors' => $stageErrors, 'entryId' => 0, 'confirmation' => '', 'spam' => false];
        }

        $entry = ['id' => $formId, 'fields' => $fields];
        if (isset($tokens[WpformsAdapter::NONCE_FIELD])) {
            $entry['nonce'] = $tokens[WpformsAdapter::NONCE_FIELD];
        }
        // Legacy anti-spam (v1): the token its script fetches is generated here, the same way.
        if ((Value::map($data['settings'] ?? [])['antispam'] ?? '') === '1') {
            $entry['token'] = $this->token()->get(true, $data);
        }

        // WPForms reads the captcha token and a few page fields from $_POST itself.
        $post = $_POST;
        $_POST = ['wpforms' => $entry] + array_intersect_key($tokens, array_flip(self::CAPTCHA_KEYS)) + $staged;
        // A classic upload field reads $_FILES itself (is_uploaded_file, its type/size rules).
        $savedFiles = $_FILES;
        $_FILES = $files;

        // JavaScript-dependent checks, switched off for this call only. Ours already ran:
        // signed binding, honeypot, minimum fill time, rate limit (and Turnstile when enabled).
        $scoped = [
            // An AJAX form only accepts admin-ajax's wpforms_submit action (and v3 anti-spam
            // flags any other POST); the bridge is a different endpoint by design.
            ['wpforms_process_before_form_data', static function ($data) {
                if (is_array($data)) {
                    $data['settings'] = ['ajax_submit' => '0'] + Value::map($data['settings'] ?? []);
                }

                return $data;
            }],
            // The signed render time comes from WPForms' own markup, which the bridge does not print.
            ['wpforms_process_time_limit_check_bypass', '__return_true'],
            // A redirect confirmation would wp_redirect() and exit inside our response.
            ['wpforms_process_entry_confirmation_redirect_confirmations', static function ($confirmations) {
                return is_array($confirmations) ? array_map(
                    static fn($c) => is_array($c) && ($c['type'] ?? 'message') !== 'message' ? ['type' => 'message', 'message' => ''] : $c,
                    $confirmations,
                ) : $confirmations;
            }],
        ];
        foreach ($scoped as [$hook, $callback]) {
            add_filter($hook, $callback);
        }

        try {
            $process = $this->process();
            $process->process($entry);
            // Keyed by the form id as an integer (PHP turns numeric string keys into ints).
            $all = is_array($process->errors) ? $process->errors : [];
            $errors = is_array($all[(int) $formId] ?? null) ? $all[(int) $formId] : [];
            // Set by any of its spam checks; with no error left, the entry was stored as spam.
            $spam = $errors === [] && !empty($process->spam_reason);
            $entryId = is_numeric($process->entry_id) ? (int) $process->entry_id : 0;
            $confirmation = $errors === [] ? $process->get_confirmation_message($data, $process->fields, $entryId) : '';
        } finally {
            foreach ($scoped as [$hook, $callback]) {
                remove_filter($hook, $callback);
            }
            $_POST = $post;
            $_FILES = $savedFiles;
            // WPForms moves accepted files out of tmp; anything left (a rejection) is ours to remove.
            self::unlinkAll($tmpPaths);
        }

        return ['errors' => $errors, 'entryId' => $entryId, 'confirmation' => $confirmation, 'spam' => $spam];
    }
}
