<?php

declare(strict_types=1);

namespace Bfforms\Builder;

use Bfforms\Value;

/**
 * The form plugins that can store builder-first forms on this site, one FormWriter each (spec
 * §14, 0.3.0 D1). Each Form element is bound to one of them through its `provider` prop.
 */
final class FormWriters
{
    /** Provider of Forms saved before 0.3.0, which carry a form id but no provider. */
    public const LEGACY = 'gf';

    /** @var array<string, FormWriter> */
    private array $writers = [];

    public function __construct(FormWriter ...$writers)
    {
        foreach ($writers as $writer) {
            $this->writers[$writer->provider()] = $writer;
        }
    }

    /**
     * Reference to one plugin form, unique across plugins (`gf:5`, `cf7:1337`): two plugins may
     * both have a form #5.
     */
    public static function ref(string $provider, string $formId): string
    {
        return $provider . ':' . $formId;
    }

    /**
     * Inverse of ref(). A bare id is a Gravity Forms form (indexed before 0.3.0).
     *
     * @return array{0: string, 1: string} provider, form id
     */
    public static function parseRef(string $ref): array
    {
        if (preg_match('/^([a-z0-9]+):(.+)$/', $ref, $m)) {
            return [$m[1], $m[2]];
        }

        return [self::LEGACY, $ref];
    }

    /** @return list<FormWriter> writers whose plugin is active, registration order */
    public function active(): array
    {
        return array_values(array_filter($this->writers, static fn(FormWriter $w): bool => $w->active()));
    }

    /** Some writer is registered (its plugin may still be inactive). */
    public function any(): bool
    {
        return $this->writers !== [];
    }

    public function has(string $provider): bool
    {
        return isset($this->writers[$provider]);
    }

    /** The writer of one provider; a no-op writer when none is registered for it. */
    public function get(string $provider): FormWriter
    {
        return $this->writers[$provider] ?? new NoFormWriter();
    }

    /**
     * Provider a Form element is bound to: the one picked in the element, else the one it was
     * last synced with, else Gravity Forms for a Form saved before 0.3.0, else the first writer
     * whose plugin is active (registration order).
     *
     * @param array<string, mixed> $props Form element props
     */
    public function providerOf(array $props): string
    {
        foreach (['provider', 'synced_provider'] as $key) {
            $provider = Value::text($props[$key] ?? '');
            if ($provider !== '') {
                return $provider;
            }
        }
        if (Value::text($props['form_id'] ?? '') !== '') {
            return self::LEGACY;
        }
        foreach ($this->writers as $provider => $writer) {
            if ($writer->active()) {
                return $provider;
            }
        }

        return (string) array_key_first($this->writers);
    }

    /**
     * Writer the next save of a Form element writes to.
     *
     * @param array<string, mixed> $props Form element props
     */
    public function for(array $props): FormWriter
    {
        return $this->get($this->providerOf($props));
    }

    /**
     * Writer of the plugin form a Form element points at now (its `form_id`): the one it was last
     * synced with. Differs from for() only between picking another plugin and the next save.
     *
     * @param array<string, mixed> $props Form element props
     */
    public function current(array $props): FormWriter
    {
        $synced = Value::text($props['synced_provider'] ?? '');
        if ($synced === '' && Value::text($props['form_id'] ?? '') !== '') {
            $synced = self::LEGACY;
        }

        return $synced !== '' ? $this->get($synced) : $this->for($props);
    }

    /**
     * Field kinds the builder offers: those at least one active plugin can store (all of them when
     * none is active). The element's settings are shared by every Form, so with two active plugins a
     * kind only one of them has stays listed, and the other plugin's sync refuses it.
     *
     * @return list<string>
     */
    public function kinds(): array
    {
        $kinds = array_merge(...array_map(static fn(FormWriter $w): array => $w->kinds(), $this->active()));

        return $kinds === [] ? array_values(Canvas::KINDS) : array_values(array_filter(Canvas::KINDS, static fn(string $k): bool => in_array($k, $kinds, true)));
    }

    /** The builder offers page breaks: an active plugin stores them, or none is active. */
    public function pages(): bool
    {
        $active = $this->active();

        return $active === [] || array_filter($active, static fn(FormWriter $w): bool => $w->pages()) !== [];
    }

    /** @return array<string, string> label => provider, for the element's select */
    public function options(): array
    {
        $out = [];
        foreach ($this->writers as $provider => $writer) {
            $out[$writer->label()] = $provider;
        }

        return $out;
    }
}
