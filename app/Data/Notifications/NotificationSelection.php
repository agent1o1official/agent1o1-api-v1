<?php

declare(strict_types=1);

namespace App\Data\Notifications;

use App\Enums\Notifications\NotificationCategory;

/** Which of someone's notifications to act on: the ids given or all of them, in one category, one workspace, or only the account's own. */
final readonly class NotificationSelection
{
    /**
     * @param  list<string>  $ids
     */
    public function __construct(
        public array $ids = [],
        public bool $all = false,
        public ?NotificationCategory $category = null,
        public ?string $workspaceId = null,
        public bool $accountOnly = false,
    ) {}
}
