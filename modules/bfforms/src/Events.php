<?php

declare(strict_types=1);

namespace Bfforms;

use Bfforms\Builder\SyncedForm;
use Bfforms\Submit\Submission;
use YOOtheme\Event;

/**
 * Public API for add-ons: YOOtheme events, the same on WordPress and Joomla. Listen in a module's
 * `events` or with Event::on(). Changing a name or removing a payload property is a breaking change.
 *
 * In a module's `events`, type the listener's parameter as `object` (or leave it untyped): given a
 * class name, YOOtheme's container tries to build that class instead of passing the payload, and fails.
 * Listeners run while the visitor waits, one after the other: queue slow work (an API call), and
 * catch your own exceptions, because one that escapes also stops the listeners after it.
 */
final class Events
{
    /** A form plugin accepted a submission and did not mark it as spam. Payload: Submission. */
    public const SUBMITTED = 'bfforms.submitted';

    /** Saving a layout wrote a Form element to its form plugin. Payload: SyncedForm. */
    public const SYNCED = 'bfforms.synced';

    public static function submitted(Submission $submission): void
    {
        self::emit(self::SUBMITTED, $submission, $submission->provider, $submission->formId);
    }

    public static function synced(SyncedForm $form): void
    {
        self::emit(self::SYNCED, $form, $form->provider, $form->formId);
    }

    /** The form is already sent (or saved) here: a failing add-on is logged and changes nothing. */
    private static function emit(string $event, object $payload, string $provider, string $formId): void
    {
        try {
            Event::emit($event, $payload);
        } catch (\Throwable $e) {
            // Class, code and throw site only: the message may quote submitted values.
            Log::write('error', ['event' => 'bfforms.listener_error', 'listener_of' => $event, 'provider' => $provider, 'form' => $formId,
                'exception' => $e::class, 'code' => (int) $e->getCode(), 'at' => basename($e->getFile()) . ':' . $e->getLine()]);
        }
    }
}
