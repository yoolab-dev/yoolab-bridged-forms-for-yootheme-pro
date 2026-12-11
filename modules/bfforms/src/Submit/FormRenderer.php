<?php

declare(strict_types=1);

namespace Bfforms\Submit;

use Bfforms\Adapter\AdapterRegistry;
use Bfforms\Adapter\FormNotFound;
use Bfforms\Adapter\UnknownProvider;

/** Everything the bridge-mode template needs besides the field items. */
final class FormRenderer
{
    public function __construct(
        private readonly AdapterRegistry $registry,
        private readonly Signer $signer,
    ) {}

    /**
     * @return array{token: string, stamp: string, hidden: array<string, string>, captcha: ?Captcha}|null
     *         null when the binding is incomplete or the form/plugin is gone
     */
    public function prepare(string $provider, string $formId, string $key, int $now): ?array
    {
        if ($provider === '' || $formId === '' || $key === '') {
            return null;
        }

        try {
            $extras = $this->registry->get($provider)->renderExtras($formId);
        } catch (UnknownProvider|FormNotFound) {
            return null;
        }

        return [
            'token' => $this->signer->signBinding(new Binding($provider, $formId, $key)),
            'stamp' => $this->signer->signTime($now),
            'hidden' => $extras->hidden,
            'captcha' => $extras->captcha,
        ];
    }
}
