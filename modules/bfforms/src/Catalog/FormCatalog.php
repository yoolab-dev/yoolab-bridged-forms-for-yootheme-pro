<?php

declare(strict_types=1);

namespace Bfforms\Catalog;

use Bfforms\Adapter\AdapterInterface;
use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Adapter\FormRef;

/**
 * Builder-facing read model: what the "Source" field shows and what "Sync fields" copies.
 * Kept free of YOOtheme classes so it is unit-testable; the controller only wraps it in HTTP.
 */
final class FormCatalog
{
    public function __construct(private readonly AdapterRegistry $registry) {}

    /**
     * @return list<array{id: string, title: string, forms: list<array{id: string, title: string}>}>
     */
    public function providers(): array
    {
        return array_map(static fn(AdapterInterface $adapter): array => [
            'id' => $adapter->id(),
            'title' => $adapter->title(),
            'forms' => array_map(static fn(FormRef $ref): array => $ref->toArray(), $adapter->listForms()),
        ], $this->registry->available());
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \Bfforms\Adapter\UnknownProvider
     * @throws \Bfforms\Adapter\FormNotFound
     */
    public function schema(string $provider, string $formId): array
    {
        $schema = $this->registry->get($provider)->getSchema($formId);

        return $schema->toArray() + ['hash' => $schema->hash()];
    }

    /**
     * Plugin markup for embed mode; empty when the binding is incomplete or stale, so a
     * deleted form or a deactivated plugin removes the form instead of breaking the page.
     */
    /**
     * @param array{size?: string, style?: string, button?: string}|null $style UIkit modifiers; null keeps the plugin's markup as is
     * @return array{html: string, hints: \Bfforms\Embed\EmbedHints}|null
     */
    public function embed(string $provider, string $formId, ?array $style = null): ?array
    {
        if ($provider === '' || $formId === '') {
            return null;
        }

        try {
            $adapter = $this->registry->get($provider);
            $html = $adapter->embedMarkup($formId);
        } catch (\Bfforms\Adapter\UnknownProvider|\Bfforms\Adapter\FormNotFound) {
            return null;
        }

        $hints = $adapter->embedHints();

        return [
            'html' => $style === null ? $html : \Bfforms\Embed\EmbedStyler::style($html, $style, $hints->plain),
            'hints' => $hints,
        ];
    }
}
