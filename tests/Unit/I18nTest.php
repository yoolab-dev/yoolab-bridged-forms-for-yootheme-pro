<?php

declare(strict_types=1);

use Bfforms\Controller\PublicEndpoint;
use Bfforms\I18n;
use Bfforms\Submit\Returned;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

require_once __DIR__ . '/../Support/YoothemeHttp.php';

const SENT = 'Thank you, your message has been sent.';

beforeEach(fn() => I18n::reset());
afterEach(fn() => I18n::reset());

/** @return list<string> every English text the plugin's code hands to I18n */
function translatable(): array
{
    $texts = [
        ...array_values((new ReflectionClassConstant(I18n::class, 'SCRIPT'))->getValue()),
        ...array_values((new ReflectionClassConstant(Returned::class, 'MESSAGES'))->getValue()),
    ];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../modules', FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            preg_match_all("/I18n::t\('([^']+)'/", (string) file_get_contents($file->getPathname()), $found);
            array_push($texts, ...$found[1]);
        }
    }
    sort($texts);

    return array_values(array_unique($texts));
}

it('has every text in every language, with its placeholders', function (string $file) {
    $texts = json_decode((string) file_get_contents($file), true, 2, JSON_THROW_ON_ERROR);
    $keys = array_keys($texts);
    sort($keys);

    expect($keys)->toBe(translatable());
    foreach ($texts as $english => $text) {
        expect(trim($text))->toBe($text)->not->toBe('')
            ->and(substr_count($text, '%count%'))->toBe(substr_count($english, '%count%'));
    }
})->with(fn() => array_combine(
    array_map(basename(...), $files = (array) glob(__DIR__ . '/../../modules/bfforms/languages/*.json')),
    array_map(fn($file) => [$file], $files),
));

it('speaks the language of the page', function (string $locale, string $expected) {
    I18n::follow(fn() => $locale);

    expect(I18n::t(SENT))->toBe($expected);
})->with([
    'WordPress' => ['de_DE', 'Vielen Dank, Ihre Nachricht wurde gesendet.'],
    'WordPress, formal' => ['de_DE_formal', 'Vielen Dank, Ihre Nachricht wurde gesendet.'],
    'Joomla' => ['de-DE', 'Vielen Dank, Ihre Nachricht wurde gesendet.'],
    'a country without a file' => ['de_AT', 'Vielen Dank, Ihre Nachricht wurde gesendet.'],
    'a language without a file' => ['ja', SENT],
    'English' => ['en_US', SENT],
    'not a locale' => ['../../../etc/passwd', SENT],
]);

it('fills in numbers', function () {
    I18n::follow(fn() => 'pt_BR');

    expect(I18n::t('Choose at most %count% files.', ['%count%' => 10]))->toContain('10')->not->toContain('%');
});

it('asks for the language each time, since a multilingual plugin settles it late', function () {
    $locale = 'en_US';
    I18n::follow(function () use (&$locale) {
        return $locale;
    });
    $before = I18n::t(SENT);
    $locale = 'fr_FR';

    expect($before)->toBe(SENT)->and(I18n::t(SENT))->not->toBe(SENT);
});

it('falls back to English when the CMS cannot say the language', function () {
    I18n::follow(fn() => throw new RuntimeException('too early'));

    expect(I18n::locale())->toBe('en_GB')->and(I18n::t(SENT))->toBe(SENT);
});

it('lets the site change a text or add a language in its own folder', function () {
    $folder = sys_get_temp_dir() . '/bfforms-' . bin2hex(random_bytes(4));
    mkdir($folder);
    file_put_contents("{$folder}/de_DE.json", (string) json_encode([SENT => 'Danke!', 'Send' => '', 'Next' => ['x']]));
    file_put_contents("{$folder}/ja.json", (string) json_encode([SENT => 'ありがとうございます。']));
    file_put_contents("{$folder}/sv_SE.json", '{broken');
    try {
        I18n::addDirectory($folder);
        $texts = [];
        foreach (['de_DE', 'ja', 'sv_SE'] as $locale) {
            I18n::follow(fn() => $locale);
            $texts[$locale] = [I18n::t(SENT), I18n::t('Send'), I18n::t('Next')];
        }

        expect($texts)->toBe([
            'de_DE' => ['Danke!', 'Senden', 'Weiter'],
            'ja' => ['ありがとうございます。', 'Send', 'Next'],
            'sv_SE' => [SENT, 'Send', 'Next'],
        ]);
    } finally {
        array_map(unlink(...), (array) glob("{$folder}/*"));
        rmdir($folder);
    }
});

it('gives the browser its texts only when they are not the ones it has', function () {
    I18n::follow(fn() => 'en_GB');
    $english = I18n::script();
    I18n::follow(fn() => 'es_ES');

    expect($english)->toBe('')->and(array_keys(json_decode(I18n::script(), true)))->toBe(['sent', 'invalid', 'rate_limited', 'error', 'network']);
});

it('answers a submission in the language of the page it came from', function (mixed $sent, string $expected) {
    $log = (string) tempnam(sys_get_temp_dir(), 'bfforms');
    ini_set('error_log', $log);
    I18n::follow(fn() => 'en_US');
    $answer = (new PublicEndpoint(fn() => throw new RuntimeException('broken')))
        ->submit(new Request(['Accept' => 'application/json'], ['_bf_lang' => $sent]), new Response());
    unlink($log);

    expect($answer->data['message'])->toBe($expected);
})->with([
    'German' => ['de_DE', 'Das Formular konnte nicht gesendet werden. Bitte versuchen Sie es später erneut.'],
    'a path' => ['../../secret', 'The form could not be sent. Please try again later.'],
    'a list' => [['de_DE'], 'The form could not be sent. Please try again later.'],
    'none' => [null, 'The form could not be sent. Please try again later.'],
]);
