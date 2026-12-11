<?php

declare(strict_types=1);

namespace Bfforms\Joomla;

use Bfforms\Forward\ForwardTrust;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * Verifies the forward secret against the hash the static-export connector for Joomla stores
 * (table `#__staticexport_secrets`, row `name = 'forward'`, column `secret_hash` =
 * `sha256:<hex>`, written by `php cli/joomla.php staticexport:forward-secret generate`).
 * Reading the row keeps the bridge free of a code dependency on the connector; the table and
 * format are part of the connector contract (exporter docs/connector-api.md → Forms).
 */
final class ConnectorForwardTrust implements ForwardTrust
{
    public const TABLE = '#__staticexport_secrets';

    /** @param \Closure(): string $storedHash the connector's hash, '' when none */
    public function __construct(private \Closure $storedHash) {}

    public static function fromJoomla(): self
    {
        return new self(static function (): string {
            try {
                $db = Factory::getContainer()->get(DatabaseInterface::class);
                $query = $db->getQuery(true)
                    ->select($db->quoteName('secret_hash'))
                    ->from($db->quoteName(self::TABLE))
                    ->where($db->quoteName('name') . ' = ' . $db->quote('forward'));
                $hash = $db->setQuery($query)->loadResult();
            } catch (\Throwable) {
                // No connector installed (table missing): nothing is trusted.
                return '';
            }

            return is_string($hash) ? $hash : '';
        });
    }

    public function verify(#[\SensitiveParameter] string $candidate): bool
    {
        // Hash first, so a missing configuration costs the same as a wrong secret.
        $given = 'sha256:' . hash('sha256', $candidate);
        $stored = ($this->storedHash)();

        // Only a hash in the connector's own format is compared; never plaintext.
        return $candidate !== ''
            && preg_match('/^sha256:[0-9a-f]{64}$/', $stored) === 1
            && hash_equals($stored, $given);
    }
}
