<?php

declare(strict_types=1);

namespace Bfforms\Submit;

/** A captcha widget rendered with the plugin's public site key (pass-through mode). */
final class Captcha
{
    public const TURNSTILE = 'turnstile';

    public function __construct(
        public readonly string $type,
        public readonly string $siteKey,
        /** Request key under which the widget posts its token and the plugin reads it. */
        public readonly string $responseField,
    ) {}
}
