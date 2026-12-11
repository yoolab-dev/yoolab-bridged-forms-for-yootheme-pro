<?php

declare(strict_types=1);

namespace Bfforms\Schema;

/**
 * A plugin form as the bridge sees it: its fields in order, plus what the renderer needs to
 * decide between bridge mode and embed mode (spec §7.1, §7.3).
 */
final class FormSchema
{
    /** No captcha configured on the plugin side. */
    public const CAPTCHA_NONE = 'none';

    /**
     * @param list<Field> $fields
     * @param string $captcha Plugin captcha: none, turnstile, recaptcha, hcaptcha or other (spec §9).
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $formId,
        public readonly string $title,
        public readonly array $fields,
        public readonly string $captcha = self::CAPTCHA_NONE,
    ) {
        $seen = [];
        foreach ($fields as $field) {
            if (isset($seen[$field->id])) {
                throw new \InvalidArgumentException(sprintf('Duplicate field id "%s" in %s form %s.', $field->id, $provider, $formId));
            }
            $seen[$field->id] = true;
        }
    }

    /** Bridge mode is possible only when every field can be rendered by the bridge. */
    public function bridgeable(): bool
    {
        return $this->unsupportedFields() === [];
    }

    /**
     * @return list<Field>
     */
    public function unsupportedFields(): array
    {
        return array_values(array_filter($this->fields, static fn(Field $f): bool => !$f->isSupported()));
    }

    /** Stable fingerprint of the schema; the registry stores it to detect plugin-side changes. */
    public function hash(): string
    {
        return hash('sha256', (string) json_encode($this->toArray(), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'formId' => $this->formId,
            'title' => $this->title,
            'captcha' => $this->captcha,
            'bridgeable' => $this->bridgeable(),
            'fields' => array_map(static fn(Field $f): array => $f->toArray(), $this->fields),
        ];
    }
}
