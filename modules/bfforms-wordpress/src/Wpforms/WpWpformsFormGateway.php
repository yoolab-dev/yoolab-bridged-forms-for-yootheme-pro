<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Wpforms;

use Bfforms\Value;

/**
 * WpformsFormGateway over WPForms' own form handler (`wpforms()->obj('form')`): add() and update()
 * are what the WPForms builder uses, and they check WPForms' capabilities themselves.
 */
final class WpWpformsFormGateway implements WpformsFormGateway
{
    public const OWNER_META = '_bfforms_owner';

    public function version(): ?string
    {
        return defined('WPFORMS_VERSION') && function_exists('wpforms') ? Value::text(constant('WPFORMS_VERSION')) : null;
    }

    public function pro(): bool
    {
        return function_exists('wpforms') && wpforms()->is_pro();
    }

    public function get(int $formId): ?array
    {
        $handler = $this->handler();
        // 'cap' => false: the front end reads the form for visitors too (logic, name inputs).
        $post = $handler?->get($formId, ['cap' => false]);
        if (!$post instanceof \WP_Post || $post->post_type !== 'wpforms') {
            return null;
        }
        $data = wpforms_decode($post->post_content);

        return [
            'id' => (int) $post->ID,
            'title' => (string) $post->post_title,
            'data' => is_array($data) ? $data : [],
            'owner' => Value::text(get_post_meta((int) $post->ID, self::OWNER_META, true)),
        ];
    }

    public function all(): array
    {
        $posts = $this->handler()?->get('', ['orderby' => 'title', 'order' => 'ASC', 'nopaging' => true, 'cap' => false]);
        $out = [];
        foreach (is_array($posts) ? $posts : [] as $post) {
            if ($post instanceof \WP_Post && $this->canEdit((int) $post->ID)) {
                $out[] = ['id' => (string) $post->ID, 'title' => (string) $post->post_title];
            }
        }

        return $out;
    }

    public function create(string $title, string $owner): int
    {
        // builder => false: WPForms adds its default notification ({all_fields}) and confirmation.
        $id = $this->handler()?->add($title, [], ['builder' => false]);
        if (!is_int($id) || $id <= 0) {
            throw new \RuntimeException('bfforms: WPForms could not create the form (permission or WPForms error)');
        }
        update_post_meta($id, self::OWNER_META, $owner);

        return $id;
    }

    public function update(int $formId, array $data): void
    {
        $data['id'] = $formId;
        // update() strips one slash level unless WPForms' slashing mode is on, where it expects
        // slashed data: slashed input is right in both cases (it is what the builder posts).
        if ($this->handler()?->update($formId, wp_slash($data)) === false) {
            throw new \RuntimeException("bfforms: WPForms could not save form {$formId} (permission or WPForms error)");
        }
    }

    public function claim(int $formId, string $owner): void
    {
        update_post_meta($formId, self::OWNER_META, $owner);
    }

    public function canCreate(): bool
    {
        return function_exists('wpforms_current_user_can') && wpforms_current_user_can('create_forms');
    }

    public function canEdit(int $formId): bool
    {
        return function_exists('wpforms_current_user_can') && wpforms_current_user_can('edit_form_single', $formId);
    }

    private function handler(): ?\WPForms_Form_Handler
    {
        $handler = function_exists('wpforms') ? wpforms()->obj('form') : null;

        return $handler instanceof \WPForms_Form_Handler ? $handler : null;
    }
}
