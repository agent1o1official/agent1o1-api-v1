<?php

declare(strict_types=1);

namespace App\Services\Ai\Calls;

use App\Services\Integrations\Secrets\PlatformSecrets;
use Throwable;

/**
 * Put a failure into the words members may see wherever it is stored: a provider's error as a plain reason, with any platform secret scrubbed.
 */
final class FailureMessage
{
    /**
     * Get the message to store for the failure.
     */
    public static function for(Throwable $e): string
    {
        return resolve(PlatformSecrets::class)->redact(ProviderErrorMessage::for($e));
    }
}
