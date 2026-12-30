<?php

declare(strict_types=1);

namespace Bfforms\Submit;

use Bfforms\I18n;

/**
 * One file PHP received for a bridge field (`f[id]` / `f[id][]` in the multipart body).
 * Adapters put it back into `$_FILES` under the key their plugin reads, for the plugin's own
 * upload handling (is_uploaded_file, type and size rules, storage).
 */
final class UploadedFile
{
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $tmpPath,
        public readonly int $error,
        public readonly int $size,
    ) {}

    /**
     * What to tell the visitor when the server refused one of these files ('' when all arrived).
     * For the uploads whose form plugin does not say it itself.
     *
     * @param list<self> $files
     */
    public static function problem(array $files): string
    {
        foreach ($files as $file) {
            if ($file->error !== UPLOAD_ERR_OK) {
                return in_array($file->error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                    ? I18n::t('This file is too large.')
                    : I18n::t('This file could not be uploaded. Please try again.');
            }
        }

        return '';
    }

    /**
     * The `$_FILES[key]` entry PHP itself would have built for this file.
     *
     * @return array{name: string, type: string, tmp_name: string, error: int, size: int}
     */
    public function toPhp(): array
    {
        return ['name' => $this->name, 'type' => $this->type, 'tmp_name' => $this->tmpPath, 'error' => $this->error, 'size' => $this->size];
    }

    /**
     * The `$_FILES[key]` entry PHP builds for `<input type="file" name="key[]" multiple>`:
     * one list per attribute.
     *
     * @param list<self> $files
     * @return array{name: list<string>, type: list<string>, tmp_name: list<string>, error: list<int>, size: list<int>}
     */
    public static function toPhpList(array $files): array
    {
        return [
            'name' => array_map(static fn(self $f): string => $f->name, $files),
            'type' => array_map(static fn(self $f): string => $f->type, $files),
            'tmp_name' => array_map(static fn(self $f): string => $f->tmpPath, $files),
            'error' => array_map(static fn(self $f): int => $f->error, $files),
            'size' => array_map(static fn(self $f): int => $f->size, $files),
        ];
    }

    /**
     * Normalises `$_FILES['f']` (PHP splits it by attribute: name[id], tmp_name[id], …, with
     * one more level for `f[id][]`) into a list of files per field id. Empty slots
     * (UPLOAD_ERR_NO_FILE) are dropped.
     *
     * @param array<mixed> $files `$_FILES['f']`
     * @return array<string, list<self>>
     */
    public static function fromPhp(array $files): array
    {
        $names = is_array($files['name'] ?? null) ? $files['name'] : [];
        $out = [];
        foreach ($names as $id => $name) {
            $id = (string) $id;
            $pick = static fn(string $attr): mixed => is_array($files[$attr] ?? null) ? ($files[$attr][$id] ?? null) : null;
            [$types, $paths, $errors, $sizes] = [$pick('type'), $pick('tmp_name'), $pick('error'), $pick('size')];
            $list = is_array($name)
                ? array_keys($name)
                : [null];
            foreach ($list as $i) {
                $at = static fn(mixed $v): mixed => $i === null ? $v : (is_array($v) ? ($v[$i] ?? null) : null);
                $file = new self(
                    (string) (is_string($at($name)) ? $at($name) : ''),
                    (string) (is_string($at($types)) ? $at($types) : ''),
                    (string) (is_string($at($paths)) ? $at($paths) : ''),
                    is_int($at($errors)) || is_numeric($at($errors)) ? (int) $at($errors) : UPLOAD_ERR_NO_FILE,
                    is_int($at($sizes)) || is_numeric($at($sizes)) ? (int) $at($sizes) : 0,
                );
                if ($file->error !== UPLOAD_ERR_NO_FILE) {
                    $out[$id][] = $file;
                }
            }
        }

        return $out;
    }
}
