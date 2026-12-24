<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Cf7;

use Bfforms\Builder\Canvas;
use Bfforms\Builder\FormWriter;

/**
 * Builder-first forms stored in Contact Form 7 (spec §14, 0.3.0). CF7 keeps a form as a text
 * template of form-tags (`[email* your-email placeholder "you@example.com"]`), so each save
 * regenerates the template from the layout, in layout order (D2):
 *
 * - one tag per field; its name is the field id, made once from the label and never renamed (D3);
 * - core props are written into the tag; any other option set in CF7 (`class:`, `minlength:`,
 *   `autocomplete:`…) is kept;
 * - tags with no element (unplaced) and tags with no name (`[response]`, `[recaptcha]`…) are kept
 *   at the end, before the existing `[submit]` tag;
 * - free HTML around the tags is replaced: the layout lives in YOOtheme;
 * - a Name field (first and last) is two text tags, `{id}-first` and `{id}-last`.
 *
 * Only the layout that created or imported a form (its form key, in post meta) may write to it.
 * Writes need CF7's own permissions.
 *
 * @phpstan-type Tag array{raw: string, type: string, base: string, required: bool, name: string, options: list<string>, values: list<string>, content: string, start: int, label?: string|null}
 */
final class Cf7FormWriter implements FormWriter
{
    public const MIN_VERSION = '5.8';

    /** Element field kind → CF7 tag type. Kind "name" is a pair of text tags (NAME_PARTS). */
    private const TYPES = [
        'text' => 'text',
        'email' => 'email',
        'tel' => 'tel',
        'url' => 'url',
        'textarea' => 'textarea',
        'number' => 'number',
        'select' => 'select',
        'radio' => 'radio',
        'checkbox' => 'checkbox',
        'consent' => 'acceptance',
        'date' => 'date',
        'hidden' => 'hidden',
        'file' => 'file',
    ];

    /** Suffixes of the two text tags of a Name field. */
    private const NAME_PARTS = ['-first', '-last'];

    /** Tag types that take `*` for required (radio is always required in CF7; acceptance uses `optional`). */
    private const STAR = ['text', 'email', 'tel', 'url', 'textarea', 'number', 'date', 'select', 'checkbox', 'file'];

    /** Tag types whose first quoted value is a placeholder when the `placeholder` option is set. */
    private const PLACEHOLDER = ['text', 'email', 'tel', 'url', 'textarea', 'number', 'date'];

    /** Tag types without a name (never fields). */
    private const NAMELESS = ['submit', 'response', 'recaptcha', 'turnstile'];

    /** CF7 field name syntax (wpcf7_is_name). */
    private const NAME = '/^[A-Za-z][-0-9A-Za-z:._]*$/';

    /** @var array<int|string, array{id: int, title: string, form: string, owner: string, mail: string}|null> */
    private array $cache = [];

    public function __construct(private readonly Cf7FormGateway $cf7) {}

    public function provider(): string
    {
        return 'cf7';
    }

    public function label(): string
    {
        return 'Contact Form 7';
    }

    public function active(): bool
    {
        return $this->cf7->version() !== null;
    }

    public function postsChoiceText(): bool
    {
        return true;
    }

    public function editUrl(string $formId): string
    {
        return ctype_digit($formId) ? admin_url('admin.php?page=wpcf7&post=' . $formId . '&action=edit') : '';
    }

    public function nameInputs(string $fieldId): array
    {
        return [$fieldId . self::NAME_PARTS[0], $fieldId . self::NAME_PARTS[1]];
    }

    public function entriesUrl(string $formId): string
    {
        // CF7 stores no entries; Flamingo (by CF7's author) does, when it is active.
        return ctype_digit($formId) && $this->cf7->flamingo() ? admin_url('admin.php?page=flamingo_inbound') : '';
    }

    public function inputName(string $formId, string $fieldId): string
    {
        return $fieldId;
    }

    public function kinds(): array
    {
        return array_values(Canvas::KINDS);
    }

    public function sync(string $formId, string $title, array $fields, string $owner): array
    {
        $version = $this->cf7->version() ?? throw new \RuntimeException('bfforms: Contact Form 7 is not active');
        if (version_compare($version, self::MIN_VERSION, '<')) {
            throw new \RuntimeException(sprintf('bfforms: Contact Form 7 %s or later is required to design forms in the builder (found %s)', self::MIN_VERSION, $version));
        }
        if ($owner === '') {
            throw new \RuntimeException('bfforms: the form has no key; save it again');
        }
        $form = $this->load($formId);
        if ($form === null) {
            if (!$this->cf7->canCreate()) {
                throw new \RuntimeException('bfforms: you are not allowed to create Contact Form 7 forms');
            }
        } else {
            if (!$this->cf7->canEdit($form['id'])) {
                throw new \RuntimeException('bfforms: you are not allowed to edit this Contact Form 7 form');
            }
            if ($form['owner'] !== $owner) {
                throw new \RuntimeException("bfforms: Contact Form 7 form {$formId} is not linked to this layout; import it from Appearance → Forms to design it here");
            }
        }
        $template = $form['form'] ?? '';
        $tags = self::scan($template);
        $existing = [];
        $nameless = [];
        $submit = null;
        foreach ($tags as $tag) {
            if ($tag['name'] === '') {
                if ($tag['base'] === 'submit') {
                    $submit ??= $tag['raw'];
                } else {
                    $nameless[] = $tag['raw'];
                }
            } else {
                $existing[$tag['name']] ??= $tag + ['label' => self::labelOf($template, $tag)];
            }
        }
        $taken = array_fill_keys(array_keys($existing), true);

        $blocks = [];
        $overwritten = [];
        $mail = [];
        foreach ($fields as ['node' => $node]) {
            $props = $node->props;
            if (($node->type ?? '') === Canvas::NATIVE) {
                // Plugin field: the CF7 tag moves with its element, untouched otherwise.
                $name = (string) ($props['field_id'] ?? '');
                if (!isset($existing[$name])) {
                    $node->props['sync_missing'] = true;
                    continue;
                }
                $tag = $existing[$name];
                unset($existing[$name]);
                $label = $tag['label'] ?? (string) ($props['label'] ?? '');
                $blocks[] = self::block($tag['base'], $label, $tag['raw']);
                $node->props = ['label' => $label, 'field_required' => $tag['required'], 'plugin_type' => $tag['base']] + $node->props;
                unset($node->props['sync_missing']);
                continue;
            }

            $kind = (string) ($props['field_kind'] ?? 'text');
            if ($kind === 'name') {
                $this->syncName($node, $existing, $taken, $blocks, $mail, $overwritten, $template);
                continue;
            }
            $base = self::TYPES[$kind] ?? 'text';
            $name = (string) ($props['field_id'] ?? '');
            $old = $existing[$name] ?? null;
            $current = $old !== null && $old['base'] === $base ? $old : null;
            $merged = Canvas::merge($props, $current !== null ? self::core($current) : []);
            $values = $merged['values'];
            foreach ($merged['conflicts'] as $key => $pair) {
                $overwritten[] = ['field' => (string) ($values['label'] ?? $name), 'option' => $key, 'plugin' => self::show($pair['plugin']), 'builder' => self::show($pair['builder'])];
            }
            if ($old === null) {
                $name = self::uniqueName((string) ($values['label'] ?? ''), $taken);
                $taken[$name] = true;
                $options = [];
            } else {
                unset($existing[$name]);
                // Same kind: every option set in CF7 stays. Kind changed in the builder: only the
                // options that mean the same for any tag (class, id) survive.
                $options = $current !== null
                    ? $old['options']
                    : array_values(array_filter($old['options'], static fn(string $o): bool => str_starts_with($o, 'class:') || str_starts_with($o, 'id:')));
            }
            $tag = self::tag($base, $name, $options, $current['values'] ?? [], $values);
            $label = (string) ($values['label'] ?? '');
            $blocks[] = self::block($base, $label, $tag['raw']);
            $mail[] = ['name' => $name, 'label' => $label, 'base' => $base];

            // Back into the element: id, merged core values, snapshot of what CF7 now holds.
            $synced = array_merge($values, self::core($tag + ['label' => $label]));
            $node->props['field_id'] = $name;
            foreach (Canvas::CORE as $key) {
                $node->props[$key] = $synced[$key] ?? null;
            }
            $node->props[Canvas::SNAPSHOT] = Canvas::encodeSnapshot($synced);
        }

        // Tags edited in CF7 with no element: kept, so their mail tags and Flamingo data stay.
        foreach ($existing as $tag) {
            $blocks[] = self::block($tag['base'], (string) ($tag['label'] ?? ''), $tag['raw']);
        }
        $unplaced = self::describeAll(array_values($existing), $template);
        foreach ($nameless as $raw) {
            $blocks[] = $raw;
        }
        $blocks[] = $submit ?? '[submit "Submit"]';
        $template = implode("\n\n", $blocks);

        $notices = [];
        if ($form === null) {
            $formId = (string) $this->cf7->create($title !== '' ? $title : 'YOOtheme form ' . gmdate('Y-m-d H:i'), $template, self::mail($title, $mail), $owner);
        } else {
            $this->cf7->update($form['id'], $template);
            // The mail belongs to CF7 after creation (D5): say which fields it leaves out.
            $missing = self::unmailed($mail, $form['mail']);
            if ($missing !== []) {
                $notices[] = sprintf('Not in the Contact Form 7 mail: %s. Add their mail-tags in the form\'s Mail tab, or they are stored (Flamingo) but not sent.', implode(', ', $missing));
            }
        }
        unset($this->cache[$formId]);

        return ['id' => $formId, 'unplaced' => $unplaced, 'overwritten' => $overwritten, 'notices' => $notices];
    }

    public function claim(string $formId, string $owner): void
    {
        $form = $this->load($formId) ?? throw new \RuntimeException("bfforms: Contact Form 7 form {$formId} does not exist");
        if (!$this->cf7->canEdit($form['id'])) {
            throw new \RuntimeException('bfforms: you are not allowed to edit this Contact Form 7 form');
        }
        $this->cf7->claim($form['id'], $owner);
        unset($this->cache[$formId]);
    }

    public function read(string $formId, string $fieldId, string $kind = ''): ?array
    {
        $template = $fieldId !== '' ? ($this->load($formId)['form'] ?? '') : '';
        $tags = self::scan($template);
        foreach ($tags as $tag) {
            if ($tag['name'] === $fieldId) {
                return self::core($tag + ['label' => self::labelOf($template, $tag)]);
            }
        }
        $pair = self::namePair($tags, $fieldId);

        return $pair !== null ? self::nameCore($pair, self::legendOf($template, $pair[0])) : null;
    }

    public function logic(string $formId, string $fieldId): ?array
    {
        // CF7 core has no conditional logic (D7).
        return null;
    }

    public function forms(): array
    {
        // Import claims the form (a write): list nothing to a user who cannot edit CF7 forms.
        return $this->cf7->canCreate() ? $this->cf7->all() : [];
    }

    public function describe(string $formId): ?array
    {
        $form = $this->load($formId);
        if ($form === null) {
            return null;
        }
        $tags = [];
        $seen = [];
        foreach (self::scan($form['form']) as $tag) {
            if ($tag['name'] !== '' && !isset($seen[$tag['name']])) {
                $seen[$tag['name']] = true;
                $tags[] = $tag + ['label' => self::labelOf($form['form'], $tag)];
            }
        }

        // CF7 has no pages (D6).
        return ['title' => $form['title'], 'pages' => [self::describeAll($tags, $form['form'])]];
    }

    /**
     * Form-tags of a CF7 template, in order. Same syntax as CF7's scanner: `[type* name options
     * "values"]`, optional `content[/type]`; options are the unquoted words, values the quoted
     * strings. `[[escaped]]` tags are skipped.
     *
     * @return list<array{raw: string, type: string, base: string, required: bool, name: string, options: list<string>, values: list<string>, content: string, start: int}>
     */
    public static function scan(string $template): array
    {
        preg_match_all('/(\[?)\[([A-Za-z][-0-9A-Za-z_]*)(\*?)(?:\s+([^\]]*?))?\s*\](?:([^\[]*?)\[\/\2\3?\])?(\]?)/u', $template, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $tags = [];
        foreach ($matches as $m) {
            if ($m[1][0] === '[' && $m[6][0] === ']') {
                continue;
            }
            $base = strtolower($m[2][0]);
            preg_match_all('/"[^"]*"|\'[^\']*\'|\S+/u', $m[4][0], $tokens);
            $options = [];
            $values = [];
            foreach ($tokens[0] as $token) {
                if ($token[0] === '"' || $token[0] === "'") {
                    $values[] = trim(substr($token, 1, -1));
                } elseif ($values === []) {
                    $options[] = $token;
                }
            }
            $name = '';
            if (!in_array($base, self::NAMELESS, true) && $options !== [] && preg_match(self::NAME, $options[0])) {
                $name = (string) array_shift($options);
            }
            $raw = substr($m[0][0], strlen($m[1][0]), strlen($m[0][0]) - strlen($m[1][0]) - strlen($m[6][0]));
            $tags[] = [
                'raw' => $raw,
                'type' => $base . $m[3][0],
                'base' => $base,
                'required' => $m[3][0] === '*',
                'name' => $name,
                'options' => $options,
                'values' => $values,
                'content' => trim($m[5][0]),
                'start' => (int) $m[0][1] + strlen($m[1][0]),
            ];
        }

        return $tags;
    }

    /**
     * Label of a tag as this writer wraps it: the text of an open `<label>` right before the tag,
     * or the `<legend>` of a choice group; null when the template has neither.
     *
     * @param array{start: int, base: string, content: string} $tag
     */
    public static function labelOf(string $template, array $tag): ?string
    {
        if ($tag['base'] === 'acceptance') {
            $text = trim(html_entity_decode(strip_tags($tag['content']), ENT_QUOTES | ENT_HTML5));

            return $text !== '' ? $text : null;
        }
        $before = substr($template, 0, $tag['start']);
        $cut = max((int) strrpos($before, ']'), 0);
        $before = substr($before, $cut);
        if (preg_match('/<label\b[^>]*>((?:(?!<\/label>).)*)$/is', $before, $m)
            || preg_match('/<legend\b[^>]*>(.*?)<\/legend>\s*(?:<[^>]+>\s*)*$/is', $before, $m)) {
            $text = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5));

            return $text !== '' ? $text : null;
        }

        return null;
    }

    /**
     * Core values as the element stores them; `label` only when the template carries one.
     *
     * @param array{base: string, required: bool, options: list<string>, values: list<string>, label?: string|null} $tag
     * @return array<string, mixed>
     */
    private static function core(array $tag): array
    {
        $base = $tag['base'];
        $options = $tag['options'];
        $placeholder = in_array($base, self::PLACEHOLDER, true) && (in_array('placeholder', $options, true) || in_array('watermark', $options, true));
        // A drop-down's prompt is its first item when `first_as_label` is set.
        $prompt = $base === 'select' && in_array('first_as_label', $options, true) && $tag['values'] !== [];
        $choices = $prompt ? array_slice($tag['values'], 1) : $tag['values'];
        $limit = self::option($options, 'limit');
        $core = [
            'field_required' => match ($base) {
                'acceptance' => !in_array('optional', $options, true),
                'radio' => true,
                default => $tag['required'],
            },
            'field_placeholder' => $placeholder || $prompt ? (string) ($tag['values'][0] ?? '') : '',
            'field_choices_text' => in_array($base, ['select', 'radio', 'checkbox'], true) ? implode("\n", $choices) : '',
            'field_default' => $base === 'hidden' ? (string) ($tag['values'][0] ?? '') : '',
            'field_accept_text' => $base === 'file' ? implode(',', array_filter(array_map('trim', explode('|', (string) self::option($options, 'filetypes'))))) : '',
            'field_maxmb' => $base === 'file' && $limit !== null ? self::megabytes($limit) : '',
            'field_multiple' => false,
            'field_maxfiles' => '',
        ];
        if (isset($tag['label']) && $tag['label'] !== '') {
            $core = ['label' => $tag['label']] + $core;
        }

        return $core;
    }

    /**
     * The tag for one element: core values written, every other option kept.
     *
     * @param list<string> $options options of the existing tag (name excluded)
     * @param list<string> $oldValues quoted values of the existing tag
     * @param array<string, mixed> $values merged core values
     * @return array{raw: string, base: string, required: bool, options: list<string>, values: list<string>}
     */
    private static function tag(string $base, string $name, array $options, array $oldValues, array $values): array
    {
        $required = !empty($values['field_required']);
        $own = ['placeholder', 'watermark', 'optional', 'first_as_label'];
        $options = array_values(array_filter($options, static fn(string $o): bool => !in_array($o, $own, true)
            && !str_starts_with($o, 'filetypes:') && !str_starts_with($o, 'limit:')));
        $quoted = [];
        $content = '';

        switch ($base) {
            case 'select':
            case 'radio':
            case 'checkbox':
                $quoted = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($values['field_choices_text'] ?? '')) ?: []), static fn(string $l): bool => $l !== ''));
                $prompt = trim((string) ($values['field_placeholder'] ?? ''));
                if ($base === 'select' && $prompt !== '') {
                    $options[] = 'first_as_label';
                    array_unshift($quoted, $prompt);
                }
                break;
            case 'hidden':
                $quoted = [(string) ($values['field_default'] ?? '')];
                break;
            case 'acceptance':
                if (!$required) {
                    $options[] = 'optional';
                }
                $content = self::text((string) ($values['label'] ?? ''));
                break;
            case 'file':
                $types = array_filter(array_map(static fn(string $e): string => ltrim(strtolower(trim($e)), '.'), explode(',', (string) ($values['field_accept_text'] ?? ''))));
                if ($types !== []) {
                    $options[] = 'filetypes:' . implode('|', array_unique($types));
                }
                if (is_numeric($values['field_maxmb'] ?? null) && (float) $values['field_maxmb'] > 0) {
                    // CF7 takes whole numbers only (limit:2mb, limit:512kb).
                    $mb = (float) $values['field_maxmb'];
                    $options[] = 'limit:' . ($mb == floor($mb) ? (int) $mb . 'mb' : (int) round($mb * 1024) . 'kb');
                }
                break;
            default:
                $placeholder = trim((string) ($values['field_placeholder'] ?? ''));
                if ($placeholder !== '') {
                    $options[] = 'placeholder';
                    $quoted = [$placeholder];
                } else {
                    // No placeholder: a value set in CF7 is its default value; it stays.
                    $quoted = $oldValues;
                }
        }

        // Values as CF7 will hand them back, so the element's snapshot matches the next read.
        $quoted = array_map(self::clean(...), $quoted);
        $star = $required && in_array($base, self::STAR, true) ? '*' : '';
        $raw = '[' . $base . $star . ' ' . $name;
        foreach ($options as $option) {
            $raw .= ' ' . $option;
        }
        foreach ($quoted as $value) {
            $raw .= ' ' . self::quote($value);
        }
        $raw .= ']';
        if ($base === 'acceptance') {
            $raw .= ' ' . $content . ' [/acceptance]';
        }

        return ['raw' => $raw, 'base' => $base, 'required' => $star === '*', 'options' => $options, 'values' => $quoted];
    }

    /** One field in the template, wrapped so labelOf() reads its label back. */
    private static function block(string $base, string $label, string $raw): string
    {
        $label = self::text($label);
        if ($label === '' || in_array($base, ['acceptance', 'hidden'], true)) {
            return $raw;
        }
        if (in_array($base, ['radio', 'checkbox'], true)) {
            return "<fieldset>\n    <legend>{$label}</legend>\n    {$raw}\n</fieldset>";
        }

        return "<label> {$label}\n    {$raw} </label>";
    }

    /**
     * Mail of a new form (D5): every field with its label, Reply-To the first email field, file
     * fields attached. After creation the mail belongs to CF7.
     *
     * @param list<array{name: string, label: string, base: string}> $fields
     * @return array{subject: string, body: string, additional_headers: string, attachments: string}
     */
    private static function mail(string $title, array $fields): array
    {
        $lines = [];
        $replyTo = '';
        $files = [];
        foreach ($fields as $f) {
            if ($f['base'] === 'file') {
                $files[] = "[{$f['name']}]";
                continue;
            }
            $tags = $f['base'] === 'name'
                ? '[' . $f['name'] . self::NAME_PARTS[0] . '] [' . $f['name'] . self::NAME_PARTS[1] . ']'
                : "[{$f['name']}]";
            $lines[] = ($f['label'] !== '' ? self::text($f['label']) : $f['name']) . ': ' . $tags;
            if ($f['base'] === 'email' && $replyTo === '') {
                $replyTo = "Reply-To: [{$f['name']}]";
            }
        }
        $lines[] = "\n-- \nThis e-mail was sent from a contact form on [_site_title] ([_site_url])";

        return [
            'subject' => '[_site_title] "' . self::text($title !== '' ? $title : 'New submission') . '"',
            'body' => implode("\n", $lines),
            'additional_headers' => $replyTo,
            'attachments' => implode("\n", $files),
        ];
    }

    /**
     * @param array{name: string, base: string, required: bool, options: list<string>, values: list<string>, label?: string|null} $tag
     * @return array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type: string}
     */
    private static function describeTag(array $tag): array
    {
        $core = self::core($tag);
        $label = (string) ($tag['label'] ?? '') ?: $tag['name'];
        // Empty kind: a CF7 tag the builder does not model, or a choice tag with options the
        // builder cannot show (free text, data sources).
        $kind = (string) (array_flip(self::TYPES)[$tag['base']] ?? '');
        foreach ($tag['options'] as $o) {
            if ($o === 'free_text' || str_starts_with($o, 'data:')) {
                $kind = '';
            }
        }

        return [
            'id' => $tag['name'],
            'label' => $label,
            'required' => (bool) $core['field_required'],
            'kind' => $kind,
            'core' => ['label' => $label] + $core,
            'type' => $tag['base'],
        ];
    }

    /**
     * A tag name from a label: `your-email`, unique, CF7 syntax, without dots (CF7 posts them as `_`).
     *
     * @param array<string, true> $taken
     * @param bool $pair also keep `{name}-first` and `{name}-last` free (Name field)
     */
    private static function uniqueName(string $label, array $taken, bool $pair = false): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label) : $label;
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        $slug = substr($slug, 0, 40);
        if ($slug === '' || !ctype_alpha($slug[0])) {
            $slug = 'field' . ($slug !== '' ? '-' . $slug : '');
        }
        $name = $slug;
        $busy = static fn(string $n): bool => isset($taken[$n]) || ($pair && (isset($taken[$n . self::NAME_PARTS[0]]) || isset($taken[$n . self::NAME_PARTS[1]])));
        for ($i = 2; $busy($name); ++$i) {
            $name = "{$slug}-{$i}";
        }

        return $name;
    }

    /**
     * Writes a Name element as two text tags in a fieldset (`{id}-first`, `{id}-last`).
     *
     * @param array<string, Tag> $existing tags by name, consumed
     * @param array<string, true> $taken
     * @param list<string> $blocks
     * @param list<array{name: string, label: string, base: string}> $mail
     * @param list<array{field: string, option: string, plugin: string, builder: string}> $overwritten
     */
    private function syncName(\stdClass $node, array &$existing, array &$taken, array &$blocks, array &$mail, array &$overwritten, string $template): void
    {
        $props = $node->props;
        $name = (string) ($props['field_id'] ?? '');
        $pair = $name !== '' ? self::namePair(array_values($existing), $name) : null;
        $merged = Canvas::merge($props, $pair !== null ? self::nameCore($pair, self::legendOf($template, $pair[0])) : []);
        $values = $merged['values'];
        foreach ($merged['conflicts'] as $key => $c) {
            $overwritten[] = ['field' => (string) ($values['label'] ?? $name), 'option' => $key, 'plugin' => self::show($c['plugin']), 'builder' => self::show($c['builder'])];
        }
        if ($pair === null) {
            $name = self::uniqueName((string) ($values['label'] ?? ''), $taken, true);
            $options = [['autocomplete:given-name'], ['autocomplete:family-name']];
        } else {
            $options = [$pair[0]['options'], $pair[1]['options']];
        }
        $taken[$name] = true;
        $label = (string) ($values['label'] ?? '');
        $required = ['field_required' => !empty($values['field_required'])];
        $parts = [];
        foreach (self::NAME_PARTS as $i => $suffix) {
            unset($existing[$name . $suffix]);
            $taken[$name . $suffix] = true;
            $parts[] = self::tag('text', $name . $suffix, $options[$i], [], $required);
        }
        $blocks[] = "<fieldset>\n    <legend>" . self::text($label) . "</legend>\n    <label> First\n        {$parts[0]['raw']} </label>\n    <label> Last\n        {$parts[1]['raw']} </label>\n</fieldset>";
        $mail[] = ['name' => $name, 'label' => $label, 'base' => 'name'];

        $synced = array_merge($values, self::nameCore($parts, $label));
        $node->props['field_id'] = $name;
        foreach (Canvas::CORE as $key) {
            $node->props[$key] = $synced[$key] ?? null;
        }
        $node->props[Canvas::SNAPSHOT] = Canvas::encodeSnapshot($synced);
    }

    /**
     * The `{id}-first` and `{id}-last` text tags of a Name field, or null when either is missing.
     *
     * @param list<Tag> $tags
     * @return array{0: Tag, 1: Tag}|null
     */
    private static function namePair(array $tags, string $name): ?array
    {
        $found = [];
        foreach ($tags as $tag) {
            foreach (self::NAME_PARTS as $i => $suffix) {
                if ($tag['name'] === $name . $suffix && $tag['base'] === 'text') {
                    $found[$i] ??= $tag;
                }
            }
        }

        return isset($found[0], $found[1]) ? [$found[0], $found[1]] : null;
    }

    /**
     * Core values of a Name field: required when its first part is.
     *
     * @param array{0: array{required: bool}, 1: array{required: bool}} $pair
     * @return array<string, mixed>
     */
    private static function nameCore(array $pair, ?string $label): array
    {
        $core = ['field_required' => (bool) $pair[0]['required'], 'field_placeholder' => '', 'field_choices_text' => '', 'field_default' => '',
            'field_accept_text' => '', 'field_maxmb' => '', 'field_multiple' => false, 'field_maxfiles' => ''];

        return $label !== null && $label !== '' ? ['label' => $label] + $core : $core;
    }

    /**
     * Legend of the fieldset holding a Name field's first tag (`<legend>Name</legend> <label> First [tag`).
     *
     * @param array{start: int} $tag
     */
    private static function legendOf(string $template, array $tag): ?string
    {
        $before = substr($template, 0, (int) $tag['start']);
        $before = substr($before, max((int) strrpos($before, ']'), 0));
        if (preg_match('/<legend\b[^>]*>(.*?)<\/legend>\s*<label\b[^>]*>[^<\[]*$/is', $before, $m)) {
            $text = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5));

            return $text !== '' ? $text : null;
        }

        return null;
    }

    /**
     * Fields of a list of tags, a `{id}-first`/`{id}-last` pair read as one Name field.
     *
     * @param list<Tag> $tags
     * @return list<array{id: string, label: string, required: bool, kind: string, core: array<string, mixed>, type: string}>
     */
    private static function describeAll(array $tags, string $template): array
    {
        $out = [];
        $done = [];
        foreach ($tags as $tag) {
            if (isset($done[$tag['name']])) {
                continue;
            }
            $base = str_ends_with($tag['name'], self::NAME_PARTS[0]) ? substr($tag['name'], 0, -strlen(self::NAME_PARTS[0])) : '';
            $pair = $base !== '' ? self::namePair($tags, $base) : null;
            if ($pair !== null) {
                $done[$pair[0]['name']] = $done[$pair[1]['name']] = true;
                $label = self::legendOf($template, $pair[0]) ?? $base;
                $out[] = ['id' => $base, 'label' => $label, 'required' => (bool) $pair[0]['required'], 'kind' => 'name', 'core' => self::nameCore($pair, $label), 'type' => 'name'];
                continue;
            }
            $out[] = self::describeTag($tag);
        }

        return $out;
    }

    /**
     * Labels of the fields the CF7 mail never mentions (subject, body, headers, attachments).
     *
     * @param list<array{name: string, label: string, base: string}> $fields
     * @return list<string>
     */
    private static function unmailed(array $fields, string $mail): array
    {
        preg_match_all('/\[(?:_raw_|_format_)?([A-Za-z][-0-9A-Za-z:._]*)/', $mail, $m);
        $used = array_flip($m[1]);
        $out = [];
        foreach ($fields as $f) {
            $names = $f['base'] === 'name' ? [$f['name'] . self::NAME_PARTS[0], $f['name'] . self::NAME_PARTS[1]] : [$f['name']];
            if (array_intersect_key(array_flip($names), $used) === []) {
                $out[] = $f['label'] !== '' ? $f['label'] : $f['name'];
            }
        }

        return $out;
    }

    /** @param list<string> $options */
    private static function option(array $options, string $key): ?string
    {
        foreach ($options as $o) {
            if (str_starts_with($o, $key . ':')) {
                return substr($o, strlen($key) + 1);
            }
        }

        return null;
    }

    /** CF7 size limit (`2mb`, `512kb`, `1048576`) in megabytes, as the element stores it. */
    private static function megabytes(string $limit): string
    {
        if (!preg_match('/^(\d+)([km]?b)?$/i', $limit, $m)) {
            return '';
        }
        $bytes = (int) $m[1] * match (strtolower($m[2] ?? '')) {
            'mb' => 1048576,
            'kb' => 1024,
            default => 1,
        };

        return rtrim(rtrim(number_format($bytes / 1048576, 2, '.', ''), '0'), '.');
    }

    /** Text safe inside the template: no tag brackets, HTML escaped, one line. */
    private static function text(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strtr($text, ['[' => '(', ']' => ')'])));

        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
    }

    /**
     * A tag value CF7 can hold: one line, no brackets (they would end the tag) and, since CF7 has no
     * quote escape, not both kinds of quote.
     */
    private static function clean(string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', strtr($value, ['[' => '(', ']' => ')'])));

        return str_contains($value, '"') && str_contains($value, "'") ? str_replace('"', '”', $value) : $value;
    }

    /** A clean() value in the quotes it does not contain. */
    private static function quote(string $value): string
    {
        return str_contains($value, '"') ? "'" . $value . "'" : '"' . $value . '"';
    }

    private static function show(mixed $v): string
    {
        if (is_bool($v)) {
            return $v ? 'yes' : 'no';
        }

        return is_scalar($v) ? (string) $v : '';
    }

    /** @return array{id: int, title: string, form: string, owner: string, mail: string}|null */
    private function load(string $formId): ?array
    {
        if (!ctype_digit($formId)) {
            return null;
        }
        if (!array_key_exists($formId, $this->cache)) {
            $this->cache[$formId] = $this->cf7->get((int) $formId);
        }

        return $this->cache[$formId];
    }
}
