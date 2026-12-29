<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Gf;

use Bfforms\Value;

/** GfFormGateway over Gravity Forms' public API (GFAPI) and its capabilities (GFCommon). */
final class WpGfFormGateway implements GfFormGateway
{
    public function version(): ?string
    {
        return class_exists(\GFAPI::class) && class_exists(\GFForms::class) ? (string) \GFForms::$version : null;
    }

    public function get(int $formId): ?array
    {
        $form = class_exists(\GFAPI::class) ? \GFAPI::get_form($formId) : false;

        // GF_Field objects → arrays (they serialise their public properties).
        return is_array($form) ? Value::map(json_decode((string) json_encode($form), true)) : null;
    }

    public function all(): array
    {
        if (!class_exists(\GFAPI::class)) {
            return [];
        }
        $out = [];
        foreach (\GFAPI::get_forms(true, false, 'title') as $form) {
            $out[] = ['id' => Value::text($form['id']), 'title' => Value::text($form['title'])];
        }

        return $out;
    }

    public function add(array $form): int
    {
        // Gravity Forms' own editor gives a new form its admin notification; GFAPI does not.
        $form['notifications'] ??= self::defaultNotifications();
        $id = \GFAPI::add_form($form);
        if ($id instanceof \WP_Error) {
            throw new \RuntimeException('bfforms: GFAPI::add_form failed: ' . $id->get_error_message());
        }

        return $id;
    }

    public function update(array $form, int $formId): void
    {
        $result = \GFAPI::update_form($form, $formId);
        if ($result instanceof \WP_Error) {
            throw new \RuntimeException("bfforms: GFAPI::update_form failed for form {$formId}: " . $result->get_error_message());
        }
    }

    public function canCreate(): bool
    {
        return $this->can('gravityforms_create_form');
    }

    public function canEdit(): bool
    {
        return $this->can('gravityforms_edit_forms');
    }

    /**
     * What the Gravity Forms editor starts a form with, under the same opt-out filter. Its own
     * method is private, so the settings are repeated here.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function defaultNotifications(): array
    {
        if (!apply_filters('gform_default_notification', true)) {
            return [];
        }
        $id = uniqid();

        return [$id => [
            'id' => $id,
            'isActive' => true,
            'name' => __('Admin Notification', 'gravityforms'),
            'event' => 'form_submission',
            'toType' => 'email',
            'to' => '{admin_email}',
            'subject' => __('New submission from', 'gravityforms') . ' {form_title}',
            'message' => '{all_fields}',
        ]];
    }

    private function can(string $capability): bool
    {
        // GF's own check: its capability, or full access through `gform_full_access`.
        return class_exists(\GFCommon::class) ? \GFCommon::current_user_can_any($capability) : current_user_can($capability);
    }
}
