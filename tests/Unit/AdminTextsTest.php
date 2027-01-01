<?php

declare(strict_types=1);

use Bfforms\I18n;
use Bfforms\Listener\LoadTranslations;
use Bfforms\Tests\Support\AdminTexts;
use YOOtheme\Translator;

require_once __DIR__ . '/../Support/YoothemeTranslator.php';

/** What the person who designs a form reads: languages/admin/<locale>.json. */
const ADMIN_LOCALES = ['pt_BR', 'es_ES', 'de_DE'];
const ADMIN_LANGUAGES = AdminTexts::MODULES . '/bfforms/languages/admin';

beforeEach(function () {
    I18n::reset();
    $this->folder = sys_get_temp_dir() . '/bfforms-' . bin2hex(random_bytes(4));
    mkdir("{$this->folder}/admin", recursive: true);
});
afterEach(function () {
    I18n::reset();
    array_map(unlink(...), (array) glob("{$this->folder}/admin/*"));
    rmdir("{$this->folder}/admin");
    rmdir($this->folder);
});

/** @return array<string, string> */
function adminFile(string $locale): array
{
    return json_decode((string) file_get_contents(ADMIN_LANGUAGES . "/{$locale}.json"), true, 2, JSON_THROW_ON_ERROR);
}

/** @return list<string> placeholders and tags, without the order: a translation may turn them around */
function shapeOf(string $text): array
{
    preg_match_all('/%\w+%%?|<[^>]+>|%s/', (string) preg_replace('/%\d\$s/', '%s', $text), $match);
    sort($match[0]);

    return array_values(array_unique($match[0]));
}

it('has exactly the texts of the source, in every language', function (string $locale) {
    $keys = array_keys(adminFile($locale));
    $matches = static fn(string $key): array => (array) preg_grep('/^' . str_replace('%s', '.+', preg_quote($key, '/')) . '$/Ds', AdminTexts::messages());

    expect(array_values(array_diff(AdminTexts::labels(), $keys)))->toBe([]) // missing
        ->and(array_values(array_filter(
            array_diff($keys, AdminTexts::labels(), ['Open in %s']), // the last one: the canvas puts the plugin's name in
            static fn(string $key): bool => $matches($key) === [],
        )))->toBe([]); // nobody says it any more
})->with(ADMIN_LOCALES);

it('keeps placeholders and tags, and leaves no text empty', function (string $locale) {
    foreach (adminFile($locale) as $english => $text) {
        expect(trim($text))->toBe($text)->not->toBe('')
            ->and(shapeOf($text))->toBe(shapeOf($english), $english);
    }
})->with(ADMIN_LOCALES);

it('translates every error and notice, whatever values are in it', function (string $locale) {
    I18n::followAdmin(static fn(): string => $locale);

    expect(AdminTexts::messages())->not->toBe([])
        ->and(array_values(array_filter(AdminTexts::messages(), static fn(string $message): bool => I18n::message($message) === $message)))->toBe([]);
})->with(ADMIN_LOCALES);

it('puts the values of a message where the language wants them', function () {
    I18n::followAdmin(static fn(): string => 'de_DE');

    expect(I18n::message('bfforms: Gravity Forms form 7 does not exist'))->toBe('bfforms: das Formular 7 in Gravity Forms existiert nicht')
        ->and(I18n::message('could not import form 7: Gravity Forms form 9 does not exist'))->toBe('das Formular 7 konnte nicht importiert werden: Gravity Forms form 9 does not exist')
        ->and(I18n::message("these fields need WPForms Pro: Phone,\nRating 100%"))->toBe("diese Felder erfordern WPForms Pro: Phone,\nRating 100%")
        ->and(I18n::message('something a form plugin said'))->toBe('something a form plugin said')
        ->and(I18n::admin('%plugin% form #%id%', ['%plugin%' => 'WPForms', '%id%' => 3]))->toBe('WPForms: Formular Nr. 3');
});

it('follows the administrator, and English when there is no file', function (string $locale, string $expected) {
    I18n::followAdmin(static fn(): string => $locale);

    expect(I18n::admin('Sync fields'))->toBe($expected);
})->with([
    ['pt_BR', 'Sincronizar campos'],
    'Joomla' => ['de-DE', 'Felder synchronisieren'],
    'Portugal' => ['pt_PT', 'Sincronizar campos'],
    'Mexico' => ['es_MX', 'Sincronizar campos'],
    'Austria' => ['de_AT', 'Felder synchronisieren'],
    'formal' => ['de_DE_formal', 'Felder synchronisieren'],
    'a language only visitors have' => ['fr_FR', 'Sync fields'],
    'unknown' => ['ja', 'Sync fields'],
    'a path' => ['../../../etc/passwd', 'Sync fields'],
    'a pattern' => ['*', 'Sync fields'],
    'a line end' => ["de_DE\n", 'Sync fields'],
    'empty' => ['', 'Sync fields'],
]);

it('is in English when the CMS cannot say who is there', function () {
    expect(I18n::admin('Sync fields'))->toBe('Sync fields');
    I18n::followAdmin(static fn() => throw new RuntimeException('too early'));

    expect(I18n::admin('Sync fields'))->toBe('Sync fields');
});

it('never mixes what visitors read with what the administrator reads', function () {
    I18n::follow(static fn(): string => 'de_DE');
    I18n::followAdmin(static fn(): string => 'pt_BR');

    expect(I18n::t('Send'))->toBe('Senden')
        ->and(I18n::t('Sync fields'))->toBe('Sync fields')
        ->and(I18n::admin('Sync fields'))->toBe('Sincronizar campos')
        ->and(I18n::admin('Send'))->toBe('Send')
        ->and(I18n::script())->toContain('Vielen Dank')->not->toContain('Sincronizar');
});

it('asks for the administrator\'s texts on no page a visitor gets', function () {
    // The administration, or the builder's preview only.
    $allowed = ['AdminPage.php', 'AdminScreen.php', 'DesignPreview.php', 'AdminController.php', 'Contained.php'];
    $templates = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(AdminTexts::MODULES, FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = (string) file_get_contents($file->getPathname());
        if (preg_match('/I18n::(admin|message)\(/', $source) !== 1 || in_array($file->getFilename(), $allowed, true)) {
            continue;
        }
        $templates[] = basename(dirname($file->getPathname(), 2));
        expect($source)->toMatch('/if \(\$isCustomizer\)|if \(!empty\(\$convert\)\)/');
    }

    expect($templates)->toEqualCanonicalizing(['bfforms_canvas', 'bfforms_form', 'bfforms_form_ref', 'bfforms_input', 'bfforms_native']);
});

it('gives the customizer our texts in its language, and never a damaged file', function (string $locale, array $expected) {
    file_put_contents("{$this->folder}/admin/pt_BR.json", '{"Sync fields": "Sinc');
    file_put_contents("{$this->folder}/admin/nl_NL.json", '"text"');
    file_put_contents("{$this->folder}/admin/it_IT.json", '{"Sync fields": "Sincronizza"}');
    $translator = new class ($locale) implements Translator {
        /** @var list<string> */
        public array $files = [];

        public function __construct(private readonly string $locale) {}

        public function getLocale(): string
        {
            return $this->locale;
        }

        public function addResource(mixed $resource, ?string $locale = null): Translator
        {
            $this->files[] = basename(dirname((string) $resource)) . '/' . basename((string) $resource);

            return $this;
        }
    };
    I18n::addDirectory($this->folder);
    (new LoadTranslations($translator))->handle();
    I18n::followAdmin(static fn(): string => $locale);

    expect($translator->files)->toBe($expected)
        ->and(I18n::admin('Sync fields') !== 'Sync fields')->toBe($expected !== []);
})->with([
    ['pt_BR', ['admin/pt_BR.json']],
    ['es_MX', ['admin/es_ES.json']],
    ['it_IT', ['admin/it_IT.json']],
    ['nl_NL', []],
    ['en_US', []],
    ['../../secret', []],
]);

it('shows a message as it is when a site\'s own translation asks for more values than it has', function () {
    file_put_contents("{$this->folder}/admin/de_DE.json", (string) json_encode(['these fields need WPForms Pro: %s' => '%s %s %s']));
    I18n::addDirectory($this->folder);
    I18n::followAdmin(static fn(): string => 'de_DE');

    expect(I18n::message('these fields need WPForms Pro: Phone'))->toBe('these fields need WPForms Pro: Phone');
});
