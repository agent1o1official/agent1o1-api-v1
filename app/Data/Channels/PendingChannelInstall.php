<?php

declare(strict_types=1);

namespace App\Data\Channels;

use App\Enums\Channels\ChannelKind;

/** An install of a platform app that someone started and has yet to finish. */
final readonly class PendingChannelInstall
{
    /** @param  string  $returnTo  the app path the member goes back to */
    public function __construct(
        public ChannelKind $kind,
        public string $workspaceId,
        public string $userId,
        public string $returnTo,
    ) {}

    /** Get the app path to go back to, saying how the install went. */
    public function returnPath(string $outcome): string
    {
        return $this->returnTo.(str_contains($this->returnTo, '?') ? '&' : '?')."{$this->kind->value}={$outcome}";
    }
}
