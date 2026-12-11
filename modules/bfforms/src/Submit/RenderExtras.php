<?php

declare(strict_types=1);

namespace Bfforms\Submit;

/**
 * Plugin-specific bits the bridge must print inside its own form so the plugin accepts the
 * submission: hidden inputs (e.g. CF7's nonce for logged-in users) and the plugin's captcha
 * widget for pass-through (spec §9). Never secrets: only public site keys.
 */
final class RenderExtras
{
    /**
     * @param array<string, string> $hidden name => value
     */
    public function __construct(
        public readonly array $hidden = [],
        public readonly ?Captcha $captcha = null,
    ) {}
}
