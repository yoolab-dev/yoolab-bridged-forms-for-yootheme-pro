<?php

declare(strict_types=1);

namespace Bfforms\Adapter;

/** CMS-specific modules register their adapters here; the element only talks to the registry. */
final class AdapterRegistry
{
    /** @var array<string, AdapterInterface> */
    private array $adapters = [];

    public function add(AdapterInterface $adapter): self
    {
        $id = $adapter->id();
        if (preg_match('/^[a-z0-9-]{1,32}$/', $id) !== 1) {
            throw new \InvalidArgumentException(sprintf('Invalid adapter id "%s".', $id));
        }
        if (isset($this->adapters[$id])) {
            throw new \LogicException(sprintf('Adapter "%s" is already registered.', $id));
        }
        $this->adapters[$id] = $adapter;

        return $this;
    }

    /** @throws UnknownProvider */
    public function get(string $id): AdapterInterface
    {
        return $this->adapters[$id] ?? throw UnknownProvider::for($id);
    }

    /**
     * Adapters whose plugin is installed and active.
     *
     * @return list<AdapterInterface>
     */
    public function available(): array
    {
        return array_values(array_filter($this->adapters, static fn(AdapterInterface $a): bool => $a->available()));
    }
}
