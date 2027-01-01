<?php

declare(strict_types=1);

/* Fluent Forms fakes: the real form data (fixture, without `editor_options`, which only its editor reads), no WordPress. */

use Bfforms\WordPress\Fluent\FluentFormGateway;
use Bfforms\WordPress\Fluent\FluentSource;

/** @return array<string, mixed> the `form_fields` of a form with every element, as Fluent Forms 7.0.1 stored them */
function ffStored(): array
{
    return json_decode((string) file_get_contents(__DIR__ . '/../Unit/fixtures/fluentform-7.0.1-all-types.json'), true)['form_fields'];
}

/**
 * @param list<array<string, mixed>>|null $fields null: every element of the fixture
 * @param array<string, mixed> $over
 * @return array{title: string, fields: list<array<string, mixed>>, payment: bool, conversational: bool}
 */
function ffForm(?array $fields = null, array $over = []): array
{
    return $over + ['title' => 'All types', 'fields' => $fields ?? ffStored()['fields'], 'payment' => false, 'conversational' => false];
}

/**
 * One element, as its editor stores it. `validation_rules` as rule => value.
 *
 * @param array<string, mixed> $settings
 * @param array<string, mixed> $attributes
 * @param array<string, mixed> $rules
 * @return array<string, mixed>
 */
function ffEl(string $element, string $name, array $settings = [], array $attributes = [], array $rules = []): array
{
    return [
        'element' => $element,
        'attributes' => ($name !== '' ? ['name' => $name] : []) + $attributes + ['value' => ''],
        'settings' => $settings + ['label' => ucfirst($name), 'validation_rules' => array_map(static fn(mixed $v): array => ['value' => $v, 'message' => 'x'], $rules + ['required' => false]), 'conditional_logics' => []],
        'uniqElKey' => 'el_' . ($name !== '' ? $name : $element),
    ];
}

/** @param list<list<array<string, mixed>>> $columns */
function ffContainer(array $columns, array $settings = []): array
{
    return ['element' => 'container', 'uniqElKey' => 'el_box', 'attributes' => [], 'settings' => $settings, 'columns' => array_map(static fn(array $c): array => ['width' => 50, 'fields' => $c], $columns)];
}

/** @param array<string, array{title: string, fields: list<array<string, mixed>>, payment: bool, conversational: bool}> $forms */
function ffsource(array $forms, ?string $version = '7.0.1'): FluentSource
{
    return new class ($forms, $version) implements FluentSource {
        /** What submit() received, for assertions. */
        public ?array $submitted = null;

        public ?array $submittedTokens = null;

        public string $submittedIp = '';

        /** What submit() answers, as WpFluentSource would after SubmissionHandlerService. */
        public array $result = ['errors' => [], 'limited' => false, 'message' => '<h2>Thank you</h2> We got it.', 'spam' => false];

        public ?string $siteKey = null;

        public string $markup = '';

        public array $hidden = [];

        public function __construct(private array $forms, private ?string $installed) {}

        public function version(): ?string
        {
            return $this->installed;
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
            return isset($this->forms[$formId]) ? $this->markup ?: "<div class='fluentform'><form id='fluentform_{$formId}'></form></div>" : null;
        }

        public function turnstile(string $formId): ?string
        {
            return $this->siteKey;
        }

        public function hiddenFields(string $formId): array
        {
            return $this->hidden;
        }

        public function submit(string $formId, array $data, array $tokens, string $clientIp): ?array
        {
            if (!isset($this->forms[$formId])) {
                return null;
            }
            $this->submitted = $data;
            $this->submittedTokens = $tokens;
            $this->submittedIp = $clientIp;

            return $this->result;
        }
    };
}

/** In-memory Fluent Forms: forms by id, permissions and mail as flags. New elements come from the fixture. */
function fakeFluentWriter(array $forms = [], ?string $version = '7.0.1'): FluentFormGateway
{
    return new class ($forms, $version) implements FluentFormGateway {
        public bool $create = true;

        public bool $edit = true;

        public bool $mails = false;

        public int $updates = 0;

        /** Changes what update() stores, as Fluent Forms does for a user who may not write HTML. */
        public ?Closure $clean = null;

        public function __construct(public array $forms, private ?string $installed) {}

        public function version(): ?string
        {
            return $this->installed;
        }

        public function get(int $formId): ?array
        {
            return $this->forms[$formId] ?? null;
        }

        public function all(): array
        {
            return array_values(array_map(static fn(array $f): array => ['id' => (string) $f['id'], 'title' => $f['title']], $this->forms));
        }

        public function element(string $element): array
        {
            foreach (ffStored()['fields'] as $f) {
                $inner = $f['element'] === 'container' ? array_merge(...array_column($f['columns'], 'fields')) : [$f];
                foreach ($inner as $one) {
                    if ($one['element'] === $element) {
                        unset($one['uniqElKey']);

                        return $one;
                    }
                }
            }
            throw new RuntimeException("no {$element} in the fixture");
        }

        public function create(string $owner): int
        {
            $id = ($this->forms === [] ? 100 : max(array_keys($this->forms))) + 1;
            $this->forms[$id] = ffFormOf($id, [], ['owner' => $owner, 'title' => "Blank Form (#{$id})"]);

            return $id;
        }

        public function update(int $formId, string $title, array $data): void
        {
            ++$this->updates;
            $this->forms[$formId]['title'] = $title;
            $this->forms[$formId]['data'] = $this->clean !== null ? ($this->clean)($data) : $data;
        }

        public function claim(int $formId, string $owner): void
        {
            $this->forms[$formId]['owner'] = $owner;
        }

        public function mails(int $formId): bool
        {
            return $this->mails;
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

/**
 * A form as the gateway answers it.
 *
 * @param list<array<string, mixed>> $fields
 * @param array<string, mixed> $over
 * @return array{id: int, title: string, data: array<string, mixed>, owner: string, problem: string}
 */
function ffFormOf(int $id, array $fields, array $over = []): array
{
    return $over + ['id' => $id, 'title' => 'T', 'owner' => 'k', 'problem' => '', 'data' => ['fields' => $fields, 'submitButton' => ['element' => 'button', 'settings' => ['button_ui' => ['text' => 'Submit Form']]]]];
}
