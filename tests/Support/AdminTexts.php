<?php

declare(strict_types=1);

namespace Bfforms\Tests\Support;

use Bfforms\Builder\Canvas;

/** What the plugin's source says to the administrator, read from the source itself: a new text cannot be forgotten. */
final class AdminTexts
{
    public const MODULES = __DIR__ . '/../../modules';

    /**
     * YOOtheme's own words: it translates them itself (or leaves them in English), and a second translation of ours would
     * change them in the whole customizer.
     */
    private const YOOTHEME = [
        'Always', 'Auto', 'Blank', 'Button', 'CSS', 'Consent', 'Content', 'Convert', 'Danger', 'Date', 'Default', 'Email', 'Expand', 'Fields',
        'Form', 'Full', 'Full width button', 'General', 'Hidden', 'Horizontal', 'Label', 'Labels', 'Large', 'Large (Desktop)', 'Medium',
        'Medium (Tablet Landscape)', 'Mode', 'Primary', 'Secondary', 'Settings', 'Size', 'Small', 'Small (Phone Landscape)', 'Stacked',
        'Style', 'Text', 'Type', 'Value', 'Website', 'Width',
    ];

    /** Only ever in the log. */
    private const LOG = ['input_text', 'WordPress has no database connection', 'the rate limit could not be counted'];

    /** A single-quoted PHP or JavaScript string. */
    private const QUOTED = "'((?:[^'\\\\]|\\\\.)++)'";

    /** @return list<string> texts looked up as they are: in the customizer, and by I18n::admin() */
    public static function labels(): array
    {
        $texts = [
            ...array_keys(Canvas::KINDS),
            // The option's name in "changed in both places".
            ...array_map(static fn(string $prop): string => str_replace('field_', '', $prop), Canvas::CORE),
            ...self::find('~\$t\(\s*' . self::QUOTED . '~', self::MODULES . '/bfforms/assets/js/customizer.js'),
            ...self::find('~\$text = ' . self::QUOTED . '~', self::MODULES . '/bfforms/src/Builder/Contained.php'),
        ];
        $places = [];
        foreach (self::files('php') as $file) {
            array_push($places, ...self::find("~function place\(\): string\s*\{\s*return " . self::QUOTED . '~', $file));
            array_push(
                $texts,
                ...self::find('~I18n::admin\(' . self::QUOTED . '~', $file),
                ...self::find('~unsupported(?:Reason: |\()' . self::QUOTED . '~', $file),
            );
            if (str_ends_with($file, 'Adapter.php')) {
                array_push($texts, ...self::find("~=> '((?:[^'\\\\]|\\\\.)+ (?:[^'\\\\]|\\\\.)+\.)'~", $file));
            }
            if (str_ends_with($file, '/element.php')) {
                array_push($texts, ...self::find("~'(?:label|description|text)' => " . self::QUOTED . '(?! \.)~', $file));
                foreach (self::find("~'options' => \[(.*?)\]~s", $file) as $options) {
                    preg_match_all('~' . self::QUOTED . ' =>~', $options, $match);
                    array_push($texts, ...$match[1]);
                }
            }
        }
        foreach ($places as $place) {
            array_push($texts, $place, 'Forms are designed once (' . $place . ') and can be placed on any page. Editing a form changes it everywhere it is placed.');
        }

        return self::tidy(array_diff($texts, self::YOOTHEME));
    }

    /** @return list<string> errors and notices as the layout and the log keep them, each value replaced by "X" */
    public static function messages(): array
    {
        $texts = ['Fluent Forms is not active', 'Convert Forms refused the form', 'Convert Forms refused the form: X'];
        foreach (self::files('php') as $file) {
            array_push(
                $texts,
                ...self::find("~new \\\\RuntimeException\((?:sprintf\()?'bfforms: ((?:[^'\\\\]|\\\\.)+)'(?! \.)~", $file),
                ...self::find('~new \\\\RuntimeException\("bfforms: ([^"]+)"(?! \.)~', $file),
                // What comes after the text is its last value.
                ...array_map(static fn(string $text): string => $text . 'X', [
                    ...self::find("~new \\\\RuntimeException\('bfforms: ((?:[^'\\\\]|\\\\.)+: )' \.~", $file),
                    ...self::find('~new \\\\RuntimeException\("bfforms: ([^"]+: )" \.~', $file),
                    ...self::find("~'text' => '((?:[^'\\\\]|\\\\.)+: )' \.~", $file),
                ]),
                ...self::find('~new self\(sprintf\(' . self::QUOTED . '~', $file),
            );
            if (str_contains($file, '/Fluent/') && !str_ends_with($file, 'Adapter.php')) {
                array_push(
                    $texts,
                    ...self::find("~'(?:text|link)' => (?:\\\$\w+, 'link' => )?" . self::QUOTED . '(?! \.)~', $file),
                    ...self::find("~=> '((?:[^'\\\\]|\\\\.)+ (?:[^'\\\\]|\\\\.)+\.)'~", $file),
                    ...self::find("~sprintf\('(Fluent Forms (?:[^'\\\\]|\\\\.)+)'~", $file),
                );
            }
            if (str_ends_with($file, 'Cf7Mail.php')) {
                [$notice] = self::find("~sprintf\(\s*'(The e-mail (?:[^'\\\\]|\\\\.)+)%s'~", $file);
                array_push($texts, $notice, $notice . self::find("~\\\$files \? '((?:[^'\\\\]|\\\\.)+)'~", $file)[0]);
            }
        }

        return self::tidy(array_diff(array_map(static fn(string $text): string => (string) preg_replace('/%s|\{\$\w+\}/', 'X', $text), $texts), self::LOG));
    }

    /** @return list<string> */
    private static function find(string $pattern, string $file): array
    {
        preg_match_all($pattern, (string) file_get_contents($file), $match);

        return $match[1];
    }

    /** @return list<string> */
    private static function files(string $extension): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::MODULES, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === $extension) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * @param array<string> $texts
     * @return list<string>
     */
    private static function tidy(array $texts): array
    {
        $texts = array_unique(array_map(static fn(string $text): string => strtr($text, ["\\'" => "'", '\\\\' => '\\']), $texts));
        sort($texts);

        return $texts;
    }
}
