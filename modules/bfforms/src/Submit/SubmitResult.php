<?php

declare(strict_types=1);

namespace Bfforms\Submit;

/**
 * Outcome of one submission, in the bridge's vocabulary (spec §8.1). Messages come from the
 * form plugin whenever it gives one, so translations and wording stay the plugin's.
 */
final class SubmitResult
{
    public const SENT = 'sent';

    public const INVALID = 'invalid';

    public const RATE_LIMITED = 'rate_limited';

    public const ERROR = 'error';

    /**
     * @param array<string, string> $errors field id => message
     * @param bool $spam the plugin took the submission but filed it as spam. Server side only: the
     *                   visitor gets the plugin's usual confirmation, as on its own form.
     */
    private function __construct(
        public readonly string $status,
        public readonly string $message = '',
        public readonly array $errors = [],
        public readonly bool $spam = false,
    ) {}

    public static function sent(string $message = '', bool $spam = false): self
    {
        return new self(self::SENT, $message, spam: $spam);
    }

    /** @param array<string, string> $errors */
    public static function invalid(string $message, array $errors = []): self
    {
        return new self(self::INVALID, $message, $errors);
    }

    public static function rateLimited(string $message): self
    {
        return new self(self::RATE_LIMITED, $message);
    }

    public static function error(string $message): self
    {
        return new self(self::ERROR, $message);
    }

    public function httpStatus(): int
    {
        return match ($this->status) {
            self::SENT => 200,
            self::INVALID => 422,
            self::RATE_LIMITED => 429,
            default => 400,
        };
    }

    /**
     * @return array{status: string, message: string, errors: array<string, string>}
     */
    public function toArray(): array
    {
        return ['status' => $this->status, 'message' => $this->message, 'errors' => $this->errors];
    }
}
