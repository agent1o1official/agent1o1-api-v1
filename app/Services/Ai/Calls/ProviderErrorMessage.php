<?php

declare(strict_types=1);

namespace App\Services\Ai\Calls;

use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Exceptions\StreamErrorException;
use PDOException;
use Throwable;

/**
 * Turn a model provider's error into words a workspace member can act on, without the provider's raw reply or our own database errors.
 */
final class ProviderErrorMessage
{
    /**
     * Get the message to show for the error.
     */
    public static function for(Throwable $e): string
    {
        return match (true) {
            $e instanceof RateLimitedException, $e instanceof ProviderOverloadedException => 'The model is busy right now. Try again in a moment.',
            $e instanceof ProviderConnectionException => "The model couldn't be reached. Try again in a moment.",
            $e instanceof InvalidApiKeyException => 'The key behind this model was refused. Pick another model or source, or ask an admin to check the provider key.',
            $e instanceof InsufficientCreditsException => 'The account behind this model is out of credit. Try again later, or pick another source.',
            $e instanceof StreamErrorException => 'The model returned an error. Try again, or pick another model or source.',
            // Its message holds SQL and the values in it.
            $e instanceof PDOException => 'Something went wrong on our side. Try again in a moment.',
            default => $e->getMessage(),
        };
    }
}
