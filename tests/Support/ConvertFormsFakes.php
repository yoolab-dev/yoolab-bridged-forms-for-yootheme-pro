<?php

declare(strict_types=1);

/* Convert Forms fakes: the real form params (fixture), no Joomla. */

use Bfforms\Joomla\ConvertForms\ConvertFormsSource;

/** Form 1 as Convert Forms 5.2.7 stores it (fields in order, keyed out). */
function cfForm(): array
{
    return json_decode((string) file_get_contents(__DIR__ . '/../Unit/fixtures/convertforms-5.2.7-all-types.json'), true);
}

/** @param array<string, array{title: string, fields: list<array<string, mixed>>, params: array<string, mixed>}> $forms */
function cfsource(array $forms, bool $active = true): ConvertFormsSource
{
    return new class ($forms, $active) implements ConvertFormsSource {
        public ?array $submitted = null;

        public ?array $submittedTokens = null;

        /** What submit() answers, as JoomlaConvertFormsSource would. */
        public array $result = ['ok' => true, 'message' => '<p>Thanks, Convert Forms got it.</p>'];

        public array $hidden = [];

        public function __construct(private array $forms, private bool $active) {}

        public function active(): bool
        {
            return $this->active;
        }

        public function forms(): array
        {
            $out = [];
            foreach ($this->forms as $id => $f) {
                $out[] = ['id' => (string) $id, 'title' => $f['title']];
            }

            return $out;
        }

        public function form(string $formId): ?array
        {
            return $this->forms[$formId] ?? null;
        }

        public function html(string $formId): ?string
        {
            return isset($this->forms[$formId]) ? "<div class='convertforms'><form id='cf_{$formId}'></form></div>" : null;
        }

        public function hiddenFields(string $formId): array
        {
            return $this->hidden;
        }

        public function submit(string $formId, array $cf, array $tokens): ?array
        {
            if (!isset($this->forms[$formId])) {
                return null;
            }
            $this->submitted = $cf;
            $this->submittedTokens = $tokens;

            return $this->result;
        }
    };
}
