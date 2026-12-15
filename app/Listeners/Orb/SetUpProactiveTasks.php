<?php

declare(strict_types=1);

namespace App\Listeners\Orb;

use App\Enums\Workspaces\Permission;
use App\Events\Integrations\AccountConnected;
use App\Models\Auth\User;
use App\Services\Orb\Tasks\ProactiveTasks;

/** When a member connects their email or calendar, set up their morning brief and check-ins. */
final readonly class SetUpProactiveTasks
{
    private const array APPS = ['gmail', 'google_calendar', 'outlook'];

    public function __construct(private ProactiveTasks $tasks) {}

    /** Handle the event. */
    public function handle(AccountConnected $event): void
    {
        $account = $event->account->loadMissing(['connector', 'workspace']);
        $user = $account->created_by === null ? null : User::query()->find($account->created_by);

        if ($user instanceof User && in_array($account->connector->key, self::APPS, true) && ($account->workspace->roleOf($user)?->has(Permission::AssistantUse) ?? false)) {
            $this->tasks->setUp($account->workspace, $user);
        }
    }
}
