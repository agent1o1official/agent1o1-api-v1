<?php

declare(strict_types=1);

namespace App\Exceptions\Workspaces;

use App\Exceptions\ApiException;

/** Thrown when a workspace is deleted while its subscription would keep renewing. */
final class WorkspaceHasRenewingSubscription extends ApiException
{
    /**
     * Create a new exception instance.
     */
    public function __construct()
    {
        parent::__construct('Cancel the subscription before deleting this workspace, or it will keep renewing.');
    }

    /** Get the HTTP status: conflict. */
    public function status(): int
    {
        return 409;
    }

    /**
     * Get the reason code callers can act on.
     *
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'active_subscription'];
    }
}
