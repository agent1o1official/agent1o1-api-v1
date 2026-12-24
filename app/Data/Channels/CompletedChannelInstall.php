<?php

declare(strict_types=1);

namespace App\Data\Channels;

use App\Models\Channels\ChannelAccount;

/** An installed platform app, and the app path the member goes back to. */
final readonly class CompletedChannelInstall
{
    public function __construct(
        public ChannelAccount $account,
        public string $returnTo,
    ) {}
}
