<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;

/** Rename, pause or re-point a connected messaging account. */
final readonly class UpdateChannelAccount
{
    public function __construct(private RecordAuditEvent $audit) {}

    /**
     * Save the changes, and the stored credentials when they changed too.
     *
     * @param  array<string, mixed>  $changes
     * @param  ?array<string, mixed>  $credentials
     */
    public function handle(Workspace $workspace, ChannelAccount $account, array $changes, ?array $credentials = null): ChannelAccount
    {
        $account->update([...$changes, ...($credentials === null ? [] : ['credentials' => $credentials])]);

        $this->audit->handle($workspace, AuditAction::ChannelAccountUpdated, $account, ['changed' => array_keys($account->getChanges())]);

        return $account;
    }
}
