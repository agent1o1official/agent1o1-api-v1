<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\ChannelManager;
use Throwable;

/** Disconnect an account: the service stops sending, and its conversations and log go with it. */
final readonly class DisconnectChannelAccount
{
    public function __construct(
        private ChannelManager $channels,
        private RecordAuditEvent $audit,
    ) {}

    /** Disconnect it. */
    public function handle(ChannelAccount $account): void
    {
        try {
            $this->channels->for($account->kind)->disconnect($account);
        } catch (Throwable $exception) {
            report($exception);
        }

        $this->audit->handle($account->workspace, AuditAction::ChannelAccountDisconnected, $account, ['kind' => $account->kind->value, 'name' => $account->name]);
        $account->delete();
    }
}
