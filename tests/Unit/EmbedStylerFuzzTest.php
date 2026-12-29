<?php

declare(strict_types=1);

use Bfforms\Embed\EmbedStyler;

/**
 * What a browser reads (PHP's HTML5 parser): elements with their attributes in document order, class aside, and
 * the text. Styling a plugin's markup may add classes and nothing else: an element or attribute that was text
 * before could be a script.
 *
 * @return list<mixed>
 */
function asRead(string $html): array
{
    $document = Dom\HTMLDocument::createFromString('<!doctype html><body><div id="root">' . $html . '</div>', LIBXML_NOERROR, 'UTF-8');
    $read = [];
    foreach ($document->querySelectorAll('#root *') as $element) {
        $attributes = [];
        foreach ($element->attributes as $attribute) {
            if ($attribute->name !== 'class') {
                $attributes[$attribute->name] = $attribute->value;
            }
        }
        ksort($attributes);
        $read[] = [strtolower($element->tagName), $attributes];
    }

    return [$read, $document->body?->textContent];
}

it('adds classes and nothing else to random markup', function () {
    mt_srand(8);
    $values = ['x', '"', "'", '>', '<b>', '&quot;', '&lt;img src=x onerror=alert(1)&gt;', '" onfocus="x', "\u{e9}", '&amp;lt;', '=', '`', '/', ' ', "\n", '--', ']]>', '&#x3c;', '</textarea>'];
    $value = static function () use ($values): string {
        $out = '';
        for ($i = mt_rand(0, 4); $i > 0; $i--) {
            $out .= $values[array_rand($values)];
        }

        return $out;
    };
    for ($round = 0; $round < 3000; $round++) {
        // As the form plugins write it: every value escaped (esc_attr, esc_textarea, esc_html).
        $e = static fn(): string => htmlspecialchars($value(), ENT_QUOTES);
        $pieces = [
            fn() => '<input type="text" name="a" value="' . $e() . '" placeholder=\'' . $e() . '\'>',
            fn() => '<textarea name="b">' . $e() . '</textarea>',
            fn() => '<label>' . $e() . '<span><input type="email"></span></label>',
            fn() => '<select name="c"><option value="' . $e() . '">' . $e() . '</option></select>',
            fn() => '<button>' . $e() . '</button>',
            fn() => '<p title="' . $e() . '">' . $e() . '</p>',
            fn() => '<svg viewBox="0 0 1 1"><title>' . $e() . '</title><path d="M0 0"/></svg>',
            fn() => '<noscript>' . $e() . '</noscript>',
            fn() => '<iframe title="' . $e() . '"></iframe>',
            fn() => '<!-- ' . str_replace('--', '', $value()) . ' -->',
            fn() => '<template><i>' . $e() . '</i></template>',
            fn() => '<script>var a = ' . json_encode($value(), JSON_HEX_TAG) . ';</script>',
        ];
        $html = '';
        for ($i = mt_rand(1, 4); $i > 0; $i--) {
            $html .= $pieces[array_rand($pieces)]();
        }
        expect(asRead(EmbedStyler::style($html, ['button' => 'primary'])))->toBe(asRead($html), $html);
    }
});
