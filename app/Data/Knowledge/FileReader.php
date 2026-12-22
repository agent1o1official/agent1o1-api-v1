<?php

declare(strict_types=1);

namespace App\Data\Knowledge;

use App\Models\Auth\User;

/** Who is asking for the text of agents' files: the files made in their conversation, and those the member can open. */
final readonly class FileReader
{
    public function __construct(
        public string $sessionId,
        public ?User $user = null,
    ) {}
}
