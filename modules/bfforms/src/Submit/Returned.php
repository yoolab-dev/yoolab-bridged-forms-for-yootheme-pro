<?php

declare(strict_types=1);

namespace Bfforms\Submit;

use Bfforms\I18n;

/** The answer to a form sent without JavaScript, read from the address the submit route went back to. */
final class Returned
{
    private const MESSAGES = [
        SubmitResult::SENT => 'Thank you, your message has been sent.',
        SubmitResult::INVALID => 'Some fields are not valid. Please check them and send again.',
        SubmitResult::RATE_LIMITED => 'Too many submissions. Try again in a few minutes.',
        SubmitResult::ERROR => 'The form could not be sent. Please try again later.',
    ];

    private function __construct(public readonly bool $sent, public readonly string $message) {}

    /**
     * @param array<mixed> $query the page's own query parameters
     * @param string $success the element's success message ('' for the standard one)
     */
    public static function to(string $key, array $query, string $success = ''): ?self
    {
        $status = $query['bf_status'] ?? null;
        if ($key === '' || ($query['bf_form'] ?? null) !== $key || !is_string($status) || $status === '') {
            return null;
        }
        $sent = $status === SubmitResult::SENT;

        return new self($sent, $sent && $success !== '' ? $success : I18n::t(self::MESSAGES[$status] ?? self::MESSAGES[SubmitResult::ERROR]));
    }

    /** The page's address with this answer in it, any older one taken out. */
    public static function address(string $page, string $status, string $key): string
    {
        $page = (string) preg_replace('/(?<=[?&])bf_(?:status|form)=[^&]*(?:&|$)/', '', $page);
        $page = rtrim($page, '?&');

        return $page . (str_contains($page, '?') ? '&' : '?') . http_build_query(['bf_status' => $status, 'bf_form' => $key])
            . ($key !== '' ? '#bf-' . rawurlencode($key) : '');
    }
}
