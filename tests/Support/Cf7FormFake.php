<?php

declare(strict_types=1);

/* What the writer of Contact Form 7 forms works with, without WordPress: a fake plugin and the builder's elements. */

use Bfforms\Builder\Canvas;
use Bfforms\WordPress\Cf7\Cf7FormGateway;
use Bfforms\WordPress\Cf7\Cf7Mail;

/** In-memory Contact Form 7: forms as template strings, permissions as flags. */
function fakeCf7(array $forms = [], ?string $version = '6.2.6'): Cf7FormGateway
{
    return new class ($forms, $version) implements Cf7FormGateway {
        public bool $create = true;
        public bool $edit = true;
        public function __construct(public array $forms, private ?string $version) {}

        public function version(): ?string
        {
            return $this->version;
        }

        public function get(int $formId): ?array
        {
            return isset($this->forms[$formId]) ? $this->forms[$formId] + ['mail' => [], 'mark' => '', 'mail_text' => implode("\n", array_filter($this->forms[$formId]['mail'] ?? [], is_string(...)))] : null;
        }

        public function all(): array
        {
            return array_values(array_map(fn($f) => ['id' => (string) $f['id'], 'title' => $f['title']], $this->forms));
        }

        public function reservedNames(): array
        {
            return ['m', 'p', 'name', 'day', 'year', 'page', 'post_type'];
        }

        public function defaultMail(): array
        {
            return [
                'subject' => '[_site_title] "[your-subject]"', 'sender' => '[_site_title] <wordpress@example.com>', 'recipient' => '[_site_admin_email]',
                'body' => "From: [your-name] [your-email]\nSubject: [your-subject]\n\nMessage Body:\n[your-message]\n\n-- \nSent from ([_site_title] [_site_url]).",
                'additional_headers' => 'Reply-To: [your-email]', 'attachments' => '', 'use_html' => 0, 'exclude_blank' => 0,
            ];
        }

        public function create(string $title, string $form, string $owner, array $mail): int
        {
            $id = ($this->forms === [] ? 0 : max(array_keys($this->forms))) + 1;
            $this->forms[$id] = ['id' => $id, 'title' => $title, 'form' => $form, 'owner' => $owner, 'mail' => $mail, 'mark' => Cf7Mail::mark($mail)];

            return $id;
        }

        public function update(int $formId, string $form, ?array $mail = null): void
        {
            $this->forms[$formId]['form'] = $form;
            if ($mail !== null) {
                $this->forms[$formId]['mail'] = $mail;
            }
            $this->forms[$formId]['mark'] = $mail !== null ? Cf7Mail::mark($mail) : '';
        }

        public function claim(int $formId, string $owner): void
        {
            $this->forms[$formId]['owner'] = $owner;
        }

        public function flamingo(): bool
        {
            return false;
        }

        public function canCreate(): bool
        {
            return $this->create;
        }

        public function canEdit(int $formId): bool
        {
            return $this->edit;
        }
    };
}

/** A Form field element as the builder saves it. */
function cf7Input(string $kind, array $props = []): stdClass
{
    $node = new stdClass();
    $node->type = Canvas::INPUT;
    $node->props = ['field_kind' => $kind] + $props;

    return $node;
}

/** @return list<array{node: stdClass, page: int}> */
function cf7Fields(stdClass ...$nodes): array
{
    return array_map(static fn(stdClass $n): array => ['node' => $n, 'page' => 1], $nodes);
}
