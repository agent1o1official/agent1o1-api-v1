<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Services\Integrations\Secrets\PlatformSecrets;
use Sentry\Event;

/** Take keys, tokens and webhook addresses out of a crash report before it leaves for the error tracker. */
final readonly class CrashReports
{
    /**
     * Path parts after which the next part is a secret: webhook tokens, public links and invitations.
     */
    private const string SECRET_PATH = '#(/(?:hooks(?:/wait)?|p|a|shares|invitations)/)[^/?\s"\']{16,}#';

    /** Clean an event. */
    public static function clean(Event $event): Event
    {
        $secrets = resolve(PlatformSecrets::class);
        $clean = fn (string $text): string => (string) preg_replace(self::SECRET_PATH, '$1[redacted]', $secrets->redact($text));

        if ($event->getMessage() !== null) {
            $event->setMessage($clean($event->getMessage()));
        }

        if ($event->getTransaction() !== null) {
            $event->setTransaction($clean($event->getTransaction()));
        }

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue($clean($exception->getValue()));
        }

        $request = $event->getRequest();

        if (is_string($request['url'] ?? null)) {
            $request['url'] = $clean($request['url']);
        }

        unset($request['query_string'], $request['data'], $request['cookies']);
        $event->setRequest($request);

        return $event;
    }
}
