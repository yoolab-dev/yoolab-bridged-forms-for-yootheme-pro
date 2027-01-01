<?php

declare(strict_types=1);

namespace Bfforms\Embed;

/**
 * What the embed script needs to know about a plugin's own front-end (spec §7.1, embed mode):
 * where it prints its response and its field errors, which form classes mean success or
 * failure, and which DOM events it fires. `response` and `tip` are class names (no dot).
 */
final class EmbedHints
{
    /**
     * @param list<string> $okStates   form classes that mean "sent"
     * @param list<string> $failStates form classes that mean "not sent"
     * @param list<string> $failEvents plugin DOM events that mean "not sent"
     * @param array<string, string> $plain class of the plugin's own look => its class for "no look of ours"; used on
     *                                     the server, where the controls get the site's look
     */
    public function __construct(
        public readonly string $response = '',
        public readonly string $tip = '',
        public readonly array $okStates = [],
        public readonly array $failStates = [],
        public readonly string $sentEvent = '',
        public readonly array $failEvents = [],
        public readonly array $plain = [],
    ) {}

    /** @return array<string, string|list<string>> */
    public function toArray(): array
    {
        return [
            'response' => $this->response,
            'tip' => $this->tip,
            'ok' => $this->okStates,
            'fail' => $this->failStates,
            'sentEvent' => $this->sentEvent,
            'failEvents' => $this->failEvents,
        ];
    }
}
