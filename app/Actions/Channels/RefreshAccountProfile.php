<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Contracts\Channels\PresentsProfile;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\ChannelManager;

/** Set how an account presents itself on its service again, after what it answers to changed. */
final readonly class RefreshAccountProfile
{
    /**
     * Create a new action instance.
     */
    public function __construct(private ChannelManager $channels) {}

    /** Refresh it, on services that show one. */
    public function handle(ChannelAccount $account): void
    {
        if (! $this->channels->supports($account->kind)) {
            return;
        }

        $driver = $this->channels->for($account->kind);

        if ($driver instanceof PresentsProfile) {
            $driver->present($account);
        }
    }
}
