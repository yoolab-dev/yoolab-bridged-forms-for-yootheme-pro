<?php

declare(strict_types=1);

namespace Bfforms\Submit;

/** The parts of an HTTP submission the handler needs, already pulled out of the request. */
final class SubmitInput
{
    /**
     * @param array<mixed> $fields the posted `f` array
     * @param array<mixed> $post   the whole parsed body (for plugin token fields)
     */
    public function __construct(
        public readonly string $bindingToken,
        public readonly string $timeToken,
        public readonly string $honeypot,
        public readonly array $fields,
        public readonly array $post,
        public readonly string $clientIp,
        public readonly int $now,
        // A replay from the static-export Worker's queue (verified forward secret): the Worker
        // rate-limited the visitor on intake and stores no IP, so the limiter is skipped.
        public readonly bool $replay = false,
    ) {}

    /** @param array<mixed> $post */
    public static function fromPost(array $post, string $clientIp, int $now, bool $replay = false): self
    {
        $str = static fn(string $k): string => is_string($post[$k] ?? null) ? $post[$k] : '';

        return new self(
            $str('_bf_form'),
            $str('_bf_t'),
            $str('_bf_hp'),
            is_array($post['f'] ?? null) ? $post['f'] : [],
            $post,
            $clientIp,
            $now,
            $replay,
        );
    }
}
