<?php

declare(strict_types=1);

/* WPForms fakes: the real form data (fixture), no WordPress. */

use Bfforms\WordPress\Wpforms\WpformsSource;

/** Form 1010 as WPForms 2.0.5.3 stores it (fields listed in order). */
function wpfForm(): array
{
    return json_decode((string) file_get_contents(__DIR__ . '/../Unit/fixtures/wpforms-2.0.5.3-all-types.json'), true);
}

/** @param array<string, array{title: string, fields: list<array<string, mixed>>, settings: array<string, mixed>}> $forms */
function wpfsource(array $forms, bool $active = true): WpformsSource
{
    return new class ($forms, $active) implements WpformsSource {
        /** What submit() received, for assertions. */
        public ?array $submitted = null;

        public ?array $submittedTokens = null;

        public array $submittedFiles = [];

        public array $submittedModern = [];

        /** What submit() answers, as WpWpformsSource would after WPForms_Process::process(). */
        public array $result = ['errors' => [], 'entryId' => 7, 'confirmation' => "<p>Thanks, WPForms got it.</p>\n", 'spam' => false];

        public ?array $captcha = null;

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
            return isset($this->forms[$formId]) ? "<div class='wpforms-container'><form id='wpforms-form-{$formId}'></form></div>" : null;
        }

        public function captcha(): ?array
        {
            return $this->captcha;
        }

        public function invalidSummary(): string
        {
            return 'Form has not been submitted, please see the errors below.';
        }

        public function confirmationClass(): string
        {
            return 'wpforms-confirmation-container-full';
        }

        public function hiddenFields(string $formId): array
        {
            return $this->hidden;
        }

        public function submit(string $formId, array $fields, array $tokens, array $files = [], array $modern = []): ?array
        {
            if (!isset($this->forms[$formId])) {
                return null;
            }
            $this->submitted = $fields;
            $this->submittedTokens = $tokens;
            $this->submittedFiles = $files;
            $this->submittedModern = $modern;

            return $this->result;
        }
    };
}
