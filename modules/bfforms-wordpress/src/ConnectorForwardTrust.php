<?php

declare(strict_types=1);

namespace Bfforms\WordPress;

use Bfforms\Forward\ForwardTrust;

/**
 * Verifies the forward secret against the hash the static-export connector stores
 * (option `static_export_forward_secret` = ['hash' => 'sha256:<hex>'], written by
 * `wp static-export forward-secret generate`). Reading the option keeps the bridge free of a
 * code dependency on the connector; the format is part of the connector contract
 * (exporter docs/connector-api.md → Forms).
 */
final class ConnectorForwardTrust implements ForwardTrust
{
    public const OPTION = 'static_export_forward_secret';

    public function verify(#[\SensitiveParameter] string $candidate): bool
    {
        // Hash first, so a missing configuration costs the same as a wrong secret.
        $given = 'sha256:' . hash('sha256', $candidate);
        $record = get_option(self::OPTION);
        $stored = is_array($record) && is_string($record['hash'] ?? null) ? $record['hash'] : '';

        return $stored !== '' && $candidate !== '' && hash_equals($stored, $given);
    }
}
