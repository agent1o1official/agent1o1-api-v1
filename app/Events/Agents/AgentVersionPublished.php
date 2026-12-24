<?php

declare(strict_types=1);

namespace App\Events\Agents;

use App\Models\Agents\AgentVersion;
use App\Models\Auth\User;
use Illuminate\Foundation\Events\Dispatchable;

/** An agent's draft was published as a new version. */
final readonly class AgentVersionPublished
{
    use Dispatchable;

    public function __construct(
        public AgentVersion $version,
        public ?User $publishedBy = null,
    ) {}
}
