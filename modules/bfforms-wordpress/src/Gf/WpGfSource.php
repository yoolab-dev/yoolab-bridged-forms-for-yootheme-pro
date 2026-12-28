<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Gf;

/** GfSource on a live WordPress with Gravity Forms active. */
final class WpGfSource implements GfSource
{
    public function active(): bool
    {
        return class_exists(\GFAPI::class) && function_exists('gravity_form');
    }

    public function forms(): array
    {
        if (!$this->active()) {
            return [];
        }
        $out = [];
        foreach (\GFAPI::get_forms(true, false) as $form) {
            $out[] = ['id' => (string) $form['id'], 'title' => (string) $form['title']];
        }

        return $out;
    }

    public function form(string $formId): ?array
    {
        if (!$this->active() || !ctype_digit($formId)) {
            return null;
        }
        $form = \GFAPI::get_form((int) $formId);
        if (!is_array($form) || empty($form['is_active']) || !empty($form['is_trash'])) {
            return null;
        }
        $fields = json_decode((string) wp_json_encode($form['fields'] ?? []), true);

        return ['title' => (string) ($form['title'] ?? ''), 'fields' => is_array($fields) ? array_values(array_filter($fields, 'is_array')) : []];
    }

    public function html(string $formId): ?string
    {
        $form = $this->form($formId);
        if ($form === null) {
            return null;
        }

        // Title and description off (the layout has its own), AJAX on, returned not echoed.
        return (string) gravity_form((int) $formId, false, false, false, null, true, 0, false);
    }

    public function revisionId(string $formId): string
    {
        return (string) \GFFormsModel::get_latest_form_revisions_id((int) $formId);
    }

    public function submit(string $formId, array $inputs, array $files = []): ?array
    {
        $form = $this->form($formId);
        if ($form === null) {
            return null;
        }
        // GF's upload field reads $_FILES itself (is_uploaded_file, its own type/size rules,
        // move into its uploads folder): swap it in for this call only and always restore it.
        $savedFiles = $_FILES;
        $_FILES = $files;
        // submit_form() merges its input into $_POST and reads it back with stripslashes. Start from
        // an empty request, or anything else the visitor posted would count as form input too:
        // `gform_save` alone makes Gravity Forms skip validation, captcha and spam checks.
        $savedPost = $_POST;
        $_POST = [];
        try {
            // A multi-page form validates every page and saves the entry only when the source
            // page is the last one (GFFormDisplay::validate); the bridge always sends all pages.
            $last = 1;
            foreach ($form['fields'] as $field) {
                $last = max($last, (int) ($field['pageNumber'] ?? 1));
            }
            $result = \GFAPI::submit_form((int) $formId, wp_slash($inputs), [], 0, $last);
        } finally {
            $_POST = $savedPost;
            $_FILES = $savedFiles;
        }
        if ($result instanceof \WP_Error) {
            return ['error' => $result->get_error_message()];
        }

        return $result;
    }

    public function invalidSummary(): string
    {
        return __('There was a problem with your submission.', 'gravityforms') . ' ' . __('Please review the fields below.', 'gravityforms');
    }

    public function hiddenFields(string $formId): array
    {
        // Logged-in visitors only: a nonce for guests would put a token for nobody in cached pages.
        return is_user_logged_in() ? [GfAdapter::NONCE_FIELD => wp_create_nonce(self::nonceAction($formId))] : [];
    }

    public function verifyToken(string $formId, string $token): bool
    {
        return !is_user_logged_in() || wp_verify_nonce($token, self::nonceAction($formId)) !== false;
    }

    private static function nonceAction(string $formId): string
    {
        return 'bfforms_gf_' . $formId;
    }
}
