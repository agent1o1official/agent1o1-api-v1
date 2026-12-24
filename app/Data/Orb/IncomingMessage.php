<?php

declare(strict_types=1);

namespace App\Data\Orb;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;

/** One message to Orb from any door: who sent it, in which workspace, what it says, and where the answer should also go. */
final readonly class IncomingMessage
{
    /**
     * @param  list<string>  $attachments  artifact ids
     */
    public function __construct(
        public User $user,
        public Workspace $workspace,
        public string $text,
        public array $attachments = [],
        public string $source = 'web',
        public ?string $topicId = null,
        public ?string $replyTo = null,
    ) {}
}
