<?php

declare(strict_types=1);

use Bfforms\Embed\EmbedStyler;

function classesOf(string $html, string $xpath): array
{
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    $out = [];
    foreach ((new DOMXPath($doc))->query($xpath) as $el) {
        $out[] = $el->getAttribute('class');
    }

    return $out;
}

$fixture = fn(): string => (string) file_get_contents(__DIR__ . '/fixtures/cf7-6.2.6-all-types.html');

it('adds the theme UIkit classes to real CF7 markup and keeps CF7 classes', function () use ($fixture) {
    $html = EmbedStyler::style($fixture(), ['size' => 'large', 'button' => 'secondary']);

    expect(classesOf($html, '//input[@name="your-email"]')[0])->toContain('wpcf7-email')->toContain('uk-input uk-form-large')
        ->and(classesOf($html, '//textarea')[0])->toContain('uk-textarea')
        ->and(classesOf($html, '//select')[0])->toContain('uk-select')
        ->and(classesOf($html, '//input[@type="checkbox"]'))->each->toContain('uk-checkbox')
        ->and(classesOf($html, '//input[@type="radio"]'))->each->toContain('uk-radio')
        ->and(classesOf($html, '//input[@type="submit"]')[0])->toBe('wpcf7-form-control wpcf7-submit has-spinner uk-button uk-button-secondary')
        ->and(classesOf($html, '//input[@type="hidden"]'))->each->not->toContain('uk-')
        ->and(classesOf($html, '//input[@type="file"]'))->each->not->toContain('uk-input');
});

it('marks labels that wrap a text control, not the ones around checkboxes', function () use ($fixture) {
    $html = EmbedStyler::style($fixture());

    expect(classesOf($html, '//label[.//input[@name="your-name"]]')[0])->toBe('uk-form-label')
        ->and(classesOf($html, '//label[.//input[@type="checkbox"]]'))->each->not->toContain('uk-form-label');
});

it('only adds classes: every element, attribute value and text of the plugin survives', function () use ($fixture) {
    $strip = function (string $html): string {
        $html = (string) preg_replace('/\s*\buk-[a-z0-9-]+/', '', $html);       // our classes
        $html = (string) preg_replace('/ class=""/', '', $html);                 // classes we created
        $html = (string) preg_replace('/\b([a-z-]+)="\1"/', '$1', $html);       // checked="checked" == checked

        return (string) preg_replace('/\s+|\/>|>/', '', html_entity_decode($html));
    };

    expect($strip(EmbedStyler::style($fixture())))->toBe($strip($fixture()));
});

it('keeps UTF-8 text and refuses unknown modifiers in class names', function () {
    $html = EmbedStyler::style('<label>Ação <input type="text" name="n"></label>', ['size' => 'x" onfocus="alert(1)', 'button' => 'Primary']);

    expect($html)->toContain('Ação')
        ->and($html)->not->toContain('onfocus')
        ->and(classesOf($html, '//input')[0])->toBe('uk-input');
});

it('returns empty or unparsable input untouched', function () {
    expect(EmbedStyler::style(''))->toBe('');
});

// A form plugin's markup is not ours to mend. The parser's complaints must stay inside it: as PHP warnings they would
// be printed into the page. (A stray end tag is a fault that every libxml reports, 2.9 as much as 2.15: the newer ones
// keep quiet about most others, so the real plugin markup above proves this on old versions only.)
it('styles broken markup without a PHP warning, and leaves libxml as it found it', function () {
    $before = libxml_use_internal_errors(false);
    $html = EmbedStyler::style('<p><input type="text" name="a"></span></p><div><b>bold</div>');
    $after = libxml_use_internal_errors($before);

    expect(classesOf($html, '//input')[0])->toBe('uk-input')
        ->and($after)->toBeFalse()
        ->and(libxml_get_errors())->toBe([]);
});
