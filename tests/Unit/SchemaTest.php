<?php

declare(strict_types=1);

use Bfforms\Adapter\AdapterInterface;
use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Adapter\UnknownProvider;
use Bfforms\Schema\Field;
use Bfforms\Schema\FormSchema;

it('rejects unknown field types and empty ids', function () {
    expect(fn() => new Field('x', 'signature'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new Field('', 'text'))->toThrow(InvalidArgumentException::class);
});

it('rejects duplicate field ids in a schema', function () {
    new FormSchema('cf7', '1', 'T', [new Field('a', 'text'), new Field('a', 'email')]);
})->throws(InvalidArgumentException::class);

function fakeAdapter(string $id, bool $available = true): AdapterInterface
{
    return new class ($id, $available) implements AdapterInterface {
        public function __construct(private string $id, private bool $available) {}

        public function id(): string
        {
            return $this->id;
        }

        public function title(): string
        {
            return strtoupper($this->id);
        }

        public function available(): bool
        {
            return $this->available;
        }

        public function listForms(): array
        {
            return [];
        }

        public function getSchema(string $formId): FormSchema
        {
            return new FormSchema($this->id, $formId, 'T', []);
        }

        public function embedMarkup(string $formId): string
        {
            return '';
        }

        public function embedHints(): \Bfforms\Embed\EmbedHints
        {
            return new \Bfforms\Embed\EmbedHints();
        }

        public function renderExtras(string $formId): \Bfforms\Submit\RenderExtras
        {
            return new \Bfforms\Submit\RenderExtras();
        }

        public function tokenFields(): array
        {
            return [];
        }

        public function submit(string $formId, array $values, array $tokens, array $files = [], string $clientIp = ''): \Bfforms\Submit\SubmitResult
        {
            return \Bfforms\Submit\SubmitResult::sent();
        }
    };
}

it('registers adapters, lists only available ones and refuses duplicates or bad ids', function () {
    $registry = (new AdapterRegistry())->add(fakeAdapter('cf7'))->add(fakeAdapter('gf', false));

    expect(array_map(fn($a) => $a->id(), $registry->available()))->toBe(['cf7'])
        ->and($registry->get('gf')->id())->toBe('gf')
        ->and(fn() => $registry->add(fakeAdapter('cf7')))->toThrow(LogicException::class)
        ->and(fn() => $registry->add(fakeAdapter('Bad Id')))->toThrow(InvalidArgumentException::class)
        ->and(fn() => $registry->get('nope'))->toThrow(UnknownProvider::class);
});
