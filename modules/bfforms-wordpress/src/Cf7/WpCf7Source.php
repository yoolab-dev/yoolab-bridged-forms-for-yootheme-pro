<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Cf7;

use Bfforms\Value;

/**
 * Reads Contact Form 7 through its public PHP classes (CF7 ≥ 5.8; read against 6.2.6).
 * Every call is guarded, so a missing or deactivated CF7 never breaks the builder.
 */
final class WpCf7Source implements Cf7Source
{
    public function active(): bool
    {
        return class_exists(\WPCF7_ContactForm::class);
    }

    public function forms(): array
    {
        if (!$this->active()) {
            return [];
        }
        $forms = [];
        foreach (\WPCF7_ContactForm::find(['posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $form) {
            $forms[] = ['id' => (string) $form->id(), 'title' => (string) $form->title()];
        }

        return $forms;
    }

    public function title(string $formId): ?string
    {
        $form = $this->form($formId);

        return $form === null ? null : (string) $form->title();
    }

    public function tags(string $formId): ?array
    {
        $form = $this->form($formId);

        return $form === null ? null : array_values($form->scan_form_tags());
    }

    public function html(string $formId): ?string
    {
        $form = $this->form($formId);

        return $form === null ? null : (string) $form->form_html();
    }

    public function hiddenFields(string $formId): array
    {
        $form = $this->form($formId);
        if ($form === null || !$form->nonce_is_active() || !is_user_logged_in()) {
            return [];
        }

        return ['_wpnonce' => (string) wpcf7_create_nonce()];
    }

    public function turnstileSiteKey(): ?string
    {
        if (!class_exists(\WPCF7_Turnstile::class)) {
            return null;
        }
        $service = \WPCF7_Turnstile::get_instance();
        $key = $service->is_active() ? (string) $service->get_sitekey() : '';

        return $key !== '' ? $key : null;
    }

    public function submit(string $formId, array $post, array $files = []): ?array
    {
        $form = $this->form($formId);
        if ($form === null) {
            return null;
        }

        // The hidden inputs CF7's own form carries (WPCF7_ContactForm::form_hidden_fields()).
        $post += [
            '_wpcf7' => (string) $form->id(),
            '_wpcf7_version' => \defined('WPCF7_VERSION') ? Value::text(\constant('WPCF7_VERSION')) : '',
            '_wpcf7_locale' => (string) $form->locale(),
            '_wpcf7_unit_tag' => 'wpcf7-f' . $form->id() . '-o1',
            '_wpcf7_container_post' => '0',
        ];

        // CF7 reads the request from $_POST (and wp_unslash()es it, as WordPress slashes
        // superglobals). Swap it for this one call only and always restore it.
        // Files go to $_FILES the same way, keyed by tag name, as PHP would have built them.
        $saved = $_POST;
        $savedFiles = $_FILES;
        $_POST = wp_slash($post);
        $_FILES = $files;

        try {
            return $form->submit();
        } finally {
            $_POST = $saved;
            $_FILES = $savedFiles;
        }
    }

    public function captcha(): string
    {
        if (class_exists(\WPCF7_Turnstile::class) && \WPCF7_Turnstile::get_instance()->is_active()) {
            return 'turnstile';
        }
        if (class_exists(\WPCF7_RECAPTCHA::class) && \WPCF7_RECAPTCHA::get_instance()->is_active()) {
            return 'recaptcha';
        }

        return 'none';
    }

    private function form(string $formId): ?\WPCF7_ContactForm
    {
        if (!$this->active() || !ctype_digit($formId)) {
            return null;
        }
        $form = \WPCF7_ContactForm::get_instance((int) $formId);

        return $form instanceof \WPCF7_ContactForm ? $form : null;
    }
}
