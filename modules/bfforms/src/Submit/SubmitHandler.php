<?php

declare(strict_types=1);

namespace Bfforms\Submit;

use Bfforms\Forward\TrustedProxies;
use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Adapter\FormNotFound;
use Bfforms\Adapter\UnknownProvider;
use Bfforms\I18n;
use Bfforms\Log;
use Bfforms\Schema\Field;

/**
 * The submit route's logic, free of HTTP and CMS classes (spec §8, §9 layer 1):
 * signed binding → honeypot → minimum fill time → rate limit → schema-filtered values →
 * the plugin's own pipeline. Our checks only ever add rejections; nothing here switches a
 * plugin check off.
 */
final class SubmitHandler
{
    public const MIN_FILL_SECONDS = 3;

    /** Longest a render stamp stays valid (two days: covers a visitor who leaves a tab open). */
    public const MAX_AGE_SECONDS = 172_800;

    public const MAX_VALUE_LENGTH = 65535;

    public const MAX_CHOICES = 200;

    /** Most files one multiple file field may carry; a single file field takes one. */
    public const MAX_FILES = 10;

    /** @var \Closure(string, array<string, scalar>): void */
    private \Closure $log;

    /** @var \Closure(Submission): void */
    private \Closure $onAccepted;

    /**
     * @param (callable(string, array<string, scalar>): void)|null $log level, context; never field values
     * @param (callable(Submission): void)|null $onAccepted told once per submission the plugin accepted and did not
     *        file as spam; must not throw (Events::submitted)
     */
    public function __construct(
        private readonly AdapterRegistry $registry,
        private readonly Signer $signer,
        private readonly RateLimiter $limiter,
        ?callable $log = null,
        ?callable $onAccepted = null,
    ) {
        $this->log = $log !== null ? \Closure::fromCallable($log) : static function (): void {};
        $this->onAccepted = $onAccepted !== null ? \Closure::fromCallable($onAccepted) : static function (): void {};
    }

    public function handle(SubmitInput $input): SubmitResult
    {
        $binding = $this->signer->verifyBinding($input->bindingToken);
        if ($binding === null) {
            $this->refused('warning', ['event' => 'bfforms.submit.bad_binding']);

            return SubmitResult::error(I18n::t('This form could not be verified. Reload the page and try again.'));
        }
        $context = ['provider' => $binding->provider, 'form' => $binding->formId, 'key' => $binding->key];

        // Honeypot: answer like a success so bots learn nothing; nothing reaches the plugin.
        if ($input->honeypot !== '') {
            $this->refused('info', $context + ['event' => 'bfforms.submit.honeypot']);

            return SubmitResult::sent();
        }

        $renderedAt = $this->signer->verifyTime($input->timeToken, $binding);
        if ($renderedAt === null || $input->now - $renderedAt < self::MIN_FILL_SECONDS) {
            $this->refused('info', $context + ['event' => 'bfforms.submit.too_fast']);

            return SubmitResult::error(I18n::t('The form was sent too quickly. Wait a moment and try again.'));
        }
        // A stamp cannot be reused forever. Cached pages stay usable: bfforms.js fetches a fresh
        // stamp when the page is old. Static pages carry the export time (forwarded: exempt).
        if (!$input->forwarded && $input->now - $renderedAt > self::MAX_AGE_SECONDS) {
            $this->refused('info', $context + ['event' => 'bfforms.submit.expired']);

            return SubmitResult::error(I18n::t('This page has expired. Reload it and try again.'));
        }

        $bucket = $this->signer->digest(self::network($input->clientIp) . '|' . $binding->provider . '|' . $binding->formId);
        if ($input->replay) {
            ($this->log)('info', $context + ['event' => 'bfforms.submit.replay']);
        } elseif (!$this->allows($bucket)) {
            $this->refused('warning', $context + ['event' => 'bfforms.submit.rate_limited']);

            return SubmitResult::rateLimited(I18n::t('Too many submissions. Try again in a few minutes.'));
        }

        try {
            $adapter = $this->registry->get($binding->provider);
            $schema = $adapter->getSchema($binding->formId);
            // Nobody can correct a replay: there, a shortened submission beats none.
            $tooMuch = $input->replay ? [] : self::tooMuch($schema->fields, $input->fields, $input->files);
            if ($tooMuch !== []) {
                ($this->log)('info', $context + ['event' => 'bfforms.submit.too_much', 'fields' => count($tooMuch)]);

                return SubmitResult::invalid(I18n::t('Some fields are not valid. Please check them and send again.'), $tooMuch);
            }
            $values = self::values($schema->fields, $input->fields);
            $tokens = array_filter(
                array_intersect_key($input->post, array_flip($adapter->tokenFields())),
                static fn($v): bool => is_string($v),
            );
            $result = $adapter->submit($binding->formId, $values, $tokens, self::files($schema->fields, $input->files), $input->clientIp);
        } catch (UnknownProvider|FormNotFound $e) {
            ($this->log)('warning', $context + ['event' => 'bfforms.submit.form_missing']);

            return SubmitResult::error(I18n::t('This form is no longer available.'));
        } catch (\Throwable $e) {
            // Class, code and throw site only: a plugin's message may quote submitted values.
            ($this->log)('error', $context + ['event' => 'bfforms.submit.plugin_error'] + Log::fault($e));

            return SubmitResult::error(I18n::t('The form could not be sent. Please try again later.'));
        }

        ($this->log)($result->status === SubmitResult::ERROR ? 'warning' : 'info', $context + ['event' => 'bfforms.submit', 'status' => $result->status, 'spam' => $result->spam]);

        if ($result->status === SubmitResult::SENT && !$result->spam) {
            ($this->onAccepted)(new Submission(
                bin2hex(random_bytes(16)),
                $binding->provider,
                $binding->formId,
                $binding->key,
                $schema->fields,
                $values,
                $input->now,
                $input->replay,
            ));
        }

        return $result;
    }

    /**
     * Logs a refusal anyone can provoke at will: at most as often as the limiter lets one event of
     * one form through, so a script cannot fill the disk.
     *
     * @param array<string, scalar> $context
     */
    private function refused(string $level, array $context): void
    {
        if ($this->allows(hash('sha256', 'log|' . implode('|', $context)))) {
            ($this->log)($level, $context);
        }
    }

    /**
     * A limiter that breaks lets the visitor through (the other checks still run), and says so in the
     * log: a form nobody can send is the worse fault.
     */
    private function allows(string $bucket): bool
    {
        try {
            return $this->limiter->hit($bucket);
        } catch (\Throwable $e) {
            ($this->log)('warning', ['event' => 'bfforms.ratelimit.unavailable'] + Log::fault($e));

            return true;
        }
    }

    /**
     * The address a rate-limit bucket counts: IPv4 as is, IPv6 by its /64 network (one
     * subscriber usually holds a whole /64, so per-address buckets are free to rotate). An
     * IPv4-mapped IPv6 address counts as its IPv4 address, not as the shared `::/64`.
     */
    public static function network(string $ip): string
    {
        $packed = TrustedProxies::pack($ip);
        if ($packed === false) {
            return $ip;
        }

        return strlen($packed) === 16 ? inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64' : (string) inet_ntop($packed);
    }

    /**
     * What values() and files() would cut off, told to the visitor instead of sent without it.
     *
     * @param list<Field> $fields
     * @param array<mixed> $posted
     * @param array<string, list<UploadedFile>> $files
     * @return array<string, string> field id => message
     */
    public static function tooMuch(array $fields, array $posted, array $files): array
    {
        $errors = [];
        foreach ($fields as $field) {
            if (!$field->isSupported()) {
                continue;
            }
            $raw = $posted[$field->id] ?? null;
            $texts = array_filter(is_array($raw) ? $raw : [$raw], is_string(...));
            $maxFiles = $field->multiple ? self::MAX_FILES : 1;
            if ($field->type === 'file') {
                if (count($files[$field->id] ?? []) > $maxFiles) {
                    $errors[$field->id] = $maxFiles === 1 ? I18n::t('Choose one file.') : I18n::t('Choose at most %count% files.', ['%count%' => $maxFiles]);
                }
            } elseif (count($texts) > self::MAX_CHOICES) {
                $errors[$field->id] = I18n::t('Choose at most %count% options.', ['%count%' => self::MAX_CHOICES]);
            } elseif (array_filter($texts, static fn(string $t): bool => mb_strlen($t) > self::MAX_VALUE_LENGTH) !== []) {
                $errors[$field->id] = I18n::t('This text is too long (at most %count% characters).', ['%count%' => self::MAX_VALUE_LENGTH]);
            }
        }

        return $errors;
    }

    /**
     * Keeps only the schema's renderable fields, with the shape each one expects. Unknown
     * keys never reach the plugin.
     *
     * @param list<Field> $fields
     * @param array<mixed> $posted
     * @return array<string, string|list<string>>
     */
    public static function values(array $fields, array $posted): array
    {
        $values = [];
        foreach ($fields as $field) {
            if (!$field->isSupported()) {
                continue;
            }
            if ($field->type === 'file') {
                // Files arrive in $_FILES, never as a value.
                continue;
            }
            $raw = $posted[$field->id] ?? null;
            if ($field->multiple) {
                $list = is_array($raw) ? array_values(array_filter($raw, 'is_string')) : (is_string($raw) ? [$raw] : []);
                $values[$field->id] = array_map(self::cap(...), array_slice($list, 0, self::MAX_CHOICES));
            } else {
                // A Checkboxes element with one choice posts a list of one: to the plugins, consent.
                if ($field->type === 'consent' && is_array($raw) && count($raw) === 1) {
                    $raw = reset($raw);
                }
                $values[$field->id] = is_string($raw) ? self::cap($raw) : '';
            }
        }

        return $values;
    }

    /**
     * Keeps only files posted for the schema's file fields, at most one per single field and
     * MAX_FILES per multiple one. Types, sizes and "required" stay the plugin's rules.
     *
     * @param list<Field> $fields
     * @param array<string, list<UploadedFile>> $posted
     * @return array<string, list<UploadedFile>>
     */
    public static function files(array $fields, array $posted): array
    {
        $files = [];
        foreach ($fields as $field) {
            if ($field->type === 'file' && ($posted[$field->id] ?? []) !== []) {
                $files[$field->id] = array_slice($posted[$field->id], 0, $field->multiple ? self::MAX_FILES : 1);
            }
        }

        return $files;
    }

    private static function cap(string $value): string
    {
        return mb_substr($value, 0, self::MAX_VALUE_LENGTH);
    }
}
