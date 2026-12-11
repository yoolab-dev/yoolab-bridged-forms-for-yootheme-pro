<?php

declare(strict_types=1);

namespace Bfforms\Forward;

/**
 * Trust in the static-export Worker (spec §9, §10). The Worker forwards submissions from a
 * static copy of the site with a shared secret; only a request carrying that secret may name
 * the visitor's IP in X-Forwarded-For (rate limits and the plugin's spam checks depend on it).
 */
interface ForwardTrust
{
    public const HEADER = 'X-Static-Export-Forward-Secret';

    /** Set to "1" by the Worker when it replays a queued submission (honoured only with the secret). */
    public const REPLAY_HEADER = 'X-Bfforms-Replay';

    /** Constant-time check of a candidate secret; false when no secret is configured. */
    public function verify(#[\SensitiveParameter] string $candidate): bool;
}
