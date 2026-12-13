<?php

declare(strict_types=1);

/* Shared Contact Form 7 fakes: plain objects in place of WordPress + CF7. */

use Bfforms\WordPress\Cf7\Cf7Source;

/** A CF7 tag as scan_form_tags() returns it (only the public properties the adapter reads). */
function cf7tag(string $type, string $name, array $options = [], array $values = [], string $content = ''): object
{
    return (object) [
        'type' => $type,
        'basetype' => rtrim($type, '*'),
        'name' => $name,
        'options' => $options,
        'values' => $values,
        'labels' => $values,
        'content' => $content,
    ];
}

/**
 * @param array<string, array{title: string, tags: list<object>}> $forms
 */
function cf7source(array $forms, string $captcha = 'none', bool $active = true): Cf7Source
{
    return new class ($forms, $captcha, $active) implements Cf7Source {
        /** What submit() received, for assertions. */
        public ?array $submitted = null;

        public array $submittedFiles = [];

        /** What submit() answers, as CF7's get_result() would. */
        public array $result = ['status' => 'mail_sent', 'message' => 'Thank you for your message. It has been sent.'];

        public ?string $siteKey = null;

        /** Thrown by submit() when set, like a plugin failing mid-submission. */
        public ?\Throwable $throw = null;

        public array $hidden = [];

        public function __construct(private array $forms, private string $captcha, private bool $active) {}

        public function hiddenFields(string $formId): array
        {
            return $this->hidden;
        }

        public function turnstileSiteKey(): ?string
        {
            return $this->siteKey;
        }

        public function submit(string $formId, array $post, array $files = []): ?array
        {
            if (!isset($this->forms[$formId])) {
                return null;
            }
            if ($this->throw !== null) {
                throw $this->throw;
            }
            $this->submitted = $post;
            $this->submittedFiles = $files;

            return $this->result;
        }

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

        public function title(string $formId): ?string
        {
            return $this->forms[$formId]['title'] ?? null;
        }

        public function tags(string $formId): ?array
        {
            return $this->forms[$formId]['tags'] ?? null;
        }

        public function html(string $formId): ?string
        {
            return isset($this->forms[$formId]) ? '<form class="wpcf7-form" data-id="' . $formId . '"></form>' : null;
        }

        public function captcha(): string
        {
            return $this->captcha;
        }
    };
}

/** A contact form using every CF7 core field type. */
function contactForm(): array
{
    return [
        'title' => 'Contact',
        'tags' => [
            cf7tag('text*', 'your-name', ['placeholder'], ['Your full name']),
            cf7tag('email*', 'your-email'),
            cf7tag('tel', 'your-phone', ['maxlength:20']),
            cf7tag('select*', 'topic', ['first_as_label'], ['Choose a topic', 'Sales', 'Support']),
            cf7tag('checkbox', 'interests', [], ['Design', 'Code']),
            cf7tag('checkbox', 'newsletter', ['exclusive'], ['Yes']),
            cf7tag('radio', 'plan', ['default:1'], ['Free', 'Pro']),
            cf7tag('textarea*', 'your-message', ['minlength:10', 'maxlength:2000']),
            cf7tag('number', 'quantity', ['min:1', 'max:10']),
            cf7tag('acceptance', 'consent', [], [], 'I agree to the <a href="/privacy">privacy policy</a>.'),
            cf7tag('hidden', 'source', [], ['landing']),
            cf7tag('file', 'attachment', ['limit:2mb', 'filetypes:pdf']),
            cf7tag('submit', '', [], ['Send']),
        ],
    ];
}
