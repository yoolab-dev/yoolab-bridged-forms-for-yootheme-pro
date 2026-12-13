<?php

declare(strict_types=1);

/* Gravity Forms fakes: the real field arrays (fixture), no WordPress. */

use Bfforms\WordPress\Gf\GfSource;

/** Form 1 as GFAPI::get_form() returned it on Gravity Forms 3.2.2, JSON-normalised. */
function gfForm(): array
{
    return json_decode((string) file_get_contents(__DIR__ . '/../Unit/fixtures/gf-3.2.2-all-types.json'), true);
}

/** @param array<string, array{title: string, fields: list<array<string, mixed>>}> $forms */
function gfsource(array $forms, bool $active = true): GfSource
{
    return new class ($forms, $active) implements GfSource {
        /** What submit() received, for assertions. */
        public ?array $submitted = null;

        public array $submittedFiles = [];

        /** What submit() answers, as GFAPI::submit_form() would. */
        public array $result = [
            'is_valid' => true,
            'page_number' => 0,
            'source_page_number' => 1,
            'confirmation_message' => "<div id='gform_confirmation_wrapper_1' class='gform_confirmation_wrapper '><div id='gform_confirmation_message_1' class='gform_confirmation_message_1 gform_confirmation_message'>Thanks, we got it.</div></div>",
            'confirmation_type' => 'message',
            'entry_id' => 7,
            'is_spam' => false,
        ];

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
            return isset($this->forms[$formId]) ? "<div class='gform_wrapper'><form id='gform_{$formId}'></form></div>" : null;
        }

        public function revisionId(string $formId): string
        {
            return '3';
        }

        public function submit(string $formId, array $inputs, array $files = []): ?array
        {
            if (!isset($this->forms[$formId])) {
                return null;
            }
            $this->submitted = $inputs;
            $this->submittedFiles = $files;

            return $this->result;
        }

        public function invalidSummary(): string
        {
            return 'There was a problem with your submission. Please review the fields below.';
        }

        /** What hiddenFields() prints and the only token verifyToken() accepts (null: a guest). */
        public ?string $nonce = null;

        public function hiddenFields(string $formId): array
        {
            return $this->nonce !== null ? [\Bfforms\WordPress\Gf\GfAdapter::NONCE_FIELD => $this->nonce] : [];
        }

        public function verifyToken(string $formId, string $token): bool
        {
            return $this->nonce === null || hash_equals($this->nonce, $token);
        }
    };
}
