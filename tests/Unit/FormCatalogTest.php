<?php

declare(strict_types=1);

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Adapter\UnknownProvider;
use Bfforms\Catalog\FormCatalog;
use Bfforms\WordPress\Cf7\Cf7Adapter;

require_once __DIR__ . '/../Support/Cf7Fakes.php';

function catalog(bool $active = true): FormCatalog
{
    return new FormCatalog((new AdapterRegistry())->add(new Cf7Adapter(cf7source(['7' => contactForm()], 'none', $active))));
}

it('lists only providers whose plugin is active, with their forms', function () {
    expect(catalog()->providers())->toBe([
        ['id' => 'cf7', 'title' => 'Contact Form 7', 'forms' => [['id' => '7', 'title' => contactForm()['title']]]],
    ])->and(catalog(false)->providers())->toBe([]);
});

it('returns the schema with its hash for sync', function () {
    $schema = catalog()->schema('cf7', '7');

    expect($schema['formId'])->toBe('7')
        ->and($schema['hash'])->toMatch('/^[0-9a-f]{64}$/')
        ->and($schema['fields'])->not->toBeEmpty();
});

it('rejects an unknown provider', function () {
    catalog()->schema('gravity', '1');
})->throws(UnknownProvider::class);

it('renders nothing in embed mode when the binding is empty or stale', function () {
    expect(catalog()->embed('', ''))->toBe('')
        ->and(catalog()->embed('cf7', '404'))->toBe('')
        ->and(catalog()->embed('nope', '7'))->toBe('')
        ->and(catalog()->embed('cf7', '7'))->toContain('wpcf7-form');
});
