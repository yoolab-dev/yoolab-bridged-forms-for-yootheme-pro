<?php

declare(strict_types=1);

use Bfforms\Builder\Canvas;
use Bfforms\Joomla\Definitions\DesignPreview;
use Bfforms\Joomla\Definitions\JoomlaDefinitionStore;

it('turns a page layout into module content: a fragment holding the rows', function () {
    $content = json_decode(JoomlaDefinitionStore::moduleContent(Canvas::starter('Contato "ç" --> x', 'convertforms')));

    expect($content->type)->toBe('fragment')
        ->and(array_column($content->children, 'type'))->toBe(['row'])
        ->and(Canvas::find($content)->props->title)->toBe('Contato "ç" --> x')
        ->and(Canvas::find($content)->props->provider)->toBe('convertforms');
});

it('finds the plugin form a stored design writes to', function () {
    $page = Canvas::imported('Contact', 'convertforms', '7', [[]], 'key');

    expect(JoomlaDefinitionStore::refOf(JoomlaDefinitionStore::moduleContent($page)))->toBe('convertforms:7')
        ->and(JoomlaDefinitionStore::refOf(JoomlaDefinitionStore::moduleContent(Canvas::starter('New'))))->toBe('')
        ->and(JoomlaDefinitionStore::refOf('not json'))->toBe('');
});

it('warns when a design nears the size of a module, and when it is over', function () {
    expect(DesignPreview::sizeWarning(40000))->toBe('')
        ->and(DesignPreview::sizeWarning(60000))->toContain('uk-alert-warning', '92%')
        ->and(DesignPreview::sizeWarning(65535))->toContain('uk-alert-warning')
        ->and(DesignPreview::sizeWarning(65536))->toContain('uk-alert-danger', 'cannot be saved');
});
