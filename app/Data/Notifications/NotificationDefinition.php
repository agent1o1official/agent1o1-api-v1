<?php

declare(strict_types=1);

namespace App\Data\Notifications;

use App\Enums\Notifications\NotificationCategory;
use App\Enums\Notifications\NotificationScope;
use App\Enums\Notifications\NotificationSeverity;

/**
 * Everything about one kind of notification except its wording.
 *
 * A mandatory one can't be switched off; one that isn't configurable isn't on
 * the settings page; needsAction puts it under the bell's "Needs action".
 */
final readonly class NotificationDefinition
{
    public function __construct(
        public NotificationCategory $category,
        public NotificationSeverity $severity,
        public NotificationScope $scope = NotificationScope::Workspace,
        public bool $defaultInApp = true,
        public bool $defaultEmail = false,
        public bool $mandatory = false,
        public bool $configurable = true,
        public bool $needsAction = false,
        public ?NotificationGrouping $grouping = null,
        public ?string $actionLabel = null,
    ) {}
}
