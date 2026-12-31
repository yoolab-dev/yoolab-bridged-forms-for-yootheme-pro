<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Cf7;

use Bfforms\Value;

/**
 * Writes Contact Form 7 forms through wpcf7_save_contact_form(), the function CF7's own editor
 * and REST API use (sanitising and hooks included). Read against CF7 6.2.6.
 */
final class WpCf7FormGateway implements Cf7FormGateway
{
    private const OWNER = '_bfforms_owner';
    private const MARK = '_bfforms_mail';

    public function version(): ?string
    {
        if (!class_exists(\WPCF7_ContactForm::class) || !\defined('WPCF7_VERSION')) {
            return null;
        }

        return Value::text(\constant('WPCF7_VERSION'));
    }

    public function get(int $formId): ?array
    {
        if ($this->version() === null) {
            return null;
        }
        $form = \WPCF7_ContactForm::get_instance($formId);
        if (!$form instanceof \WPCF7_ContactForm) {
            return null;
        }

        return [
            'id' => (int) $form->id(),
            'title' => (string) $form->title(),
            'form' => Value::text($form->prop('form')),
            'owner' => Value::text(get_post_meta((int) $form->id(), self::OWNER, true)),
            'mail' => Value::map($form->prop('mail')),
            'mail_text' => self::mailText($form),
            'mark' => Value::text(get_post_meta((int) $form->id(), self::MARK, true)),
        ];
    }

    private static function mailText(\WPCF7_ContactForm $form): string
    {
        $text = '';
        foreach (['mail', 'mail_2'] as $prop) {
            $mail = $form->prop($prop);
            if (!is_array($mail) || ($prop === 'mail_2' && empty($mail['active']))) {
                continue;
            }
            foreach (['subject', 'sender', 'recipient', 'body', 'additional_headers', 'attachments'] as $key) {
                $text .= "\n" . (is_string($mail[$key] ?? null) ? $mail[$key] : '');
            }
        }

        return $text;
    }

    public function all(): array
    {
        if ($this->version() === null) {
            return [];
        }
        $forms = [];
        foreach (\WPCF7_ContactForm::find(['posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $form) {
            $forms[] = ['id' => (string) $form->id(), 'title' => (string) $form->title()];
        }

        return $forms;
    }

    public function reservedNames(): array
    {
        // Every query variable of this site: WordPress' own, those of its post types and taxonomies, and through the
        // filter, which WordPress itself asks only while it answers a page, those of plugins.
        $wp = $GLOBALS['wp'] ?? null;

        return $wp instanceof \WP ? array_values(array_filter((array) apply_filters('query_vars', $wp->public_query_vars), is_string(...))) : [];
    }

    public function defaultMail(): array
    {
        return Value::map(\WPCF7_ContactFormTemplate::get_default('mail'));
    }

    public function create(string $title, string $form, string $owner, array $mail): int
    {
        $saved = wpcf7_save_contact_form([
            'id' => -1,
            'title' => $title,
            'form' => $form,
            'mail' => $mail,
        ]);
        if (!$saved instanceof \WPCF7_ContactForm || (int) $saved->id() <= 0) {
            throw new \RuntimeException('bfforms: Contact Form 7 did not save the new form');
        }
        update_post_meta((int) $saved->id(), self::OWNER, $owner);
        self::markMail($saved);

        return (int) $saved->id();
    }

    public function update(int $formId, string $form, ?array $mail = null): void
    {
        $saved = wpcf7_save_contact_form(['id' => $formId, 'form' => $form] + ($mail !== null ? ['mail' => $mail] : []));
        if (!$saved instanceof \WPCF7_ContactForm) {
            throw new \RuntimeException("bfforms: Contact Form 7 did not save form {$formId}");
        }
        if ($mail !== null) {
            self::markMail($saved);
        } elseif ($formId > 0) {
            delete_post_meta($formId, self::MARK);
        }
    }

    /** The mark is made from what CF7 kept, which its sanitising may have changed. */
    private static function markMail(\WPCF7_ContactForm $saved): void
    {
        update_post_meta((int) $saved->id(), self::MARK, Cf7Mail::mark(Value::map($saved->prop('mail'))));
    }

    public function claim(int $formId, string $owner): void
    {
        update_post_meta($formId, self::OWNER, $owner);
    }

    public function flamingo(): bool
    {
        return class_exists(\Flamingo_Inbound_Message::class);
    }

    public function canCreate(): bool
    {
        return current_user_can('wpcf7_edit_contact_forms');
    }

    public function canEdit(int $formId): bool
    {
        return current_user_can('wpcf7_edit_contact_form', $formId);
    }
}
