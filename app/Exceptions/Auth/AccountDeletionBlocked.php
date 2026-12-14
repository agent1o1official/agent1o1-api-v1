<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

use App\Exceptions\ApiException;

/** An account that still owns workspaces others use or that will be charged again. */
final class AccountDeletionBlocked extends ApiException
{
    /**
     * @param  list<array{id: string, name: string, reasons: list<string>}>  $workspaces
     */
    public function __construct(public readonly array $workspaces)
    {
        parent::__construct('Hand over, empty or cancel the workspaces you own before deleting your account.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 409;
    }

    /**
     * Get the workspaces in the way.
     *
     * @return array<string, mixed>
     */
    public function errors(): array
    {
        return ['workspaces' => $this->workspaces];
    }
}
