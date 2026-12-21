<?php

declare(strict_types=1);

namespace App\Services\Ai\Routing;

use Illuminate\Container\Attributes\Singleton;

/** Remember which platform endpoints a routed call may still fall back to, so each pays its allowance only when it is tried. */
#[Singleton]
final class PendingFallbacks
{
    /** @var list<array{provider: string, workspaceId: ?string}> */
    private array $pending = [];

    /**
     * Replace what is pending with the hops after the call's lead, in the order they will be tried.
     *
     * @param  list<array{provider: string, workspaceId: ?string}>  $hops
     */
    public function remember(array $hops): void
    {
        $this->pending = array_values($hops);
    }

    /**
     * Take the hop that will be tried next, or null when none is left.
     *
     * @return array{provider: string, workspaceId: ?string}|null
     */
    public function next(): ?array
    {
        return array_shift($this->pending);
    }
}
