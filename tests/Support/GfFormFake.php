<?php

declare(strict_types=1);

/* What the writer of Gravity Forms forms works with, without WordPress. In a file of its own: two test files use it, and
   each test file must run alone (the mutation run gives every file its own process). */

use Bfforms\WordPress\Gf\GfFormGateway;

/** In-memory Gravity Forms: forms as arrays, permissions as flags. */
function fakeGf(array $forms = []): GfFormGateway
{
    return new class ($forms) implements GfFormGateway {
        public bool $create = true;
        public bool $edit = true;
        public int $writes = 0;

        public function __construct(public array $forms) {}

        public function version(): ?string
        {
            return '3.0.2';
        }

        public function get(int $formId): ?array
        {
            return $this->forms[$formId] ?? null;
        }

        public function all(): array
        {
            return array_values(array_map(fn($f) => ['id' => (string) $f['id'], 'title' => (string) $f['title']], $this->forms));
        }

        public function add(array $form): int
        {
            $id = ($this->forms === [] ? 0 : max(array_keys($this->forms))) + 1;
            $this->forms[$id] = ['id' => $id] + $form;
            ++$this->writes;

            return $id;
        }

        public function update(array $form, int $formId): void
        {
            $this->forms[$formId] = $form;
            ++$this->writes;
        }

        public function canCreate(): bool
        {
            return $this->create;
        }

        public function canEdit(): bool
        {
            return $this->edit;
        }
    };
}
