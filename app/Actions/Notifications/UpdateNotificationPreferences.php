<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Models\Auth\User;
use App\Models\Notifications\AccountNotificationPreference;
use App\Models\Notifications\NotificationPreference;
use App\Models\Workspaces\Workspace;
use App\Services\Notifications\PreferenceResolver;

/** Save where someone gets notifications, for the account or one workspace. */
final readonly class UpdateNotificationPreferences
{
    /**
     * Create a new action instance.
     */
    public function __construct(private PreferenceResolver $resolver) {}

    /**
     * Save each change; a field left out keeps its current value, or what the member would get today for a new setting.
     *
     * @param  list<array{key: string, in_app?: bool, email?: bool, email_digest?: bool}>  $changes
     */
    public function handle(User $user, ?Workspace $workspace, array $changes): void
    {
        foreach ($changes as $change) {
            $values = array_intersect_key($change, ['in_app' => true, 'email' => true, 'email_digest' => true]);

            if ($workspace instanceof Workspace) {
                $preference = NotificationPreference::query()->firstOrNew(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'key' => $change['key']]);
            } else {
                $preference = AccountNotificationPreference::query()->firstOrNew(['user_id' => $user->id, 'key' => $change['key']]);
            }

            if (! $preference->exists) {
                $preference->fill($this->inherited($user, $workspace, $change['key']));
            }

            $preference->fill($values)->save();
        }
    }

    /**
     * Get what the member gets today for the key, so a first change to one field leaves the others as they were.
     *
     * @return array{in_app: bool, email: bool, email_digest: bool}|array{}
     */
    private function inherited(User $user, ?Workspace $workspace, string $key): array
    {
        $event = NotificationType::tryFrom($key);

        if (! $event instanceof NotificationType) {
            return [];
        }

        $current = $this->resolver->resolve($user, $event, $workspace?->id);

        return ['in_app' => $current->inApp, 'email' => $current->email, 'email_digest' => $current->digest];
    }
}
