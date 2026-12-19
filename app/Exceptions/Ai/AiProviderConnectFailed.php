<?php

declare(strict_types=1);

namespace App\Exceptions\Ai;

use App\Exceptions\ApiException;

/**
 * Thrown when a one-click AI provider connection can't be started, finished or renewed.
 *
 * A retryable failure, such as the provider being unreachable, leaves an existing connection as it is.
 */
final class AiProviderConnectFailed extends ApiException
{
    public function __construct(string $message, public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }

    /** Make the error for a provider that can't be reached. */
    public static function unreachable(string $label): self
    {
        return new self("Couldn't reach {$label}. Try again in a moment.", retryable: true);
    }

    /** Make the error for a provider that refused. */
    public static function refused(string $label, int $status): self
    {
        return new self("{$label} refused the connection (HTTP {$status}). Try connecting again.");
    }

    /** Make the error for a connection that can't be renewed. */
    public static function cannotRefresh(string $label): self
    {
        return new self("The {$label} connection expired and couldn't be renewed. Connect it again.");
    }

    /** Get the HTTP status: the request can't be done as asked. */
    public function status(): int
    {
        return 422;
    }
}
