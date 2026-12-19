<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_list_new_users', category: 'notion')]
class NotionListNewUsersNode extends AbstractNotionNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Notion: List New Users';
    }

    public function description(): string
    {
        return 'Lists the people in the workspace, newest last.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                ...$this->credentialFields(),

            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $users = array_values(array_filter(
            array_map($this->shapeUser(...), $this->list($context, 'get', '/users', $config, [], 500)),
            fn (array $user): bool => $user['type'] === 'person',
        ));

        return ['users' => $users];
    }

    /**
     * Where the item list sits in execute()'s output.
     */
    protected function triggerItemsPath(): ?string
    {
        return 'users';
    }

    /**
     * The last people of the list: new members are added at its end.
     */
    public function triggerItems(array $output, array $config): array
    {
        $users = array_values(array_filter((array) ($output['users'] ?? []), is_array(...)));

        return Cast::rows(array_slice($users, -max(1, Cast::int(config('triggers.poll_max_items')))));
    }

    /**
     * The name shown in Triggers & Events.
     */
    public function triggerName(): string
    {
        return 'Notion: New workspace member';
    }

    /**
     * The description shown in Triggers & Events.
     */
    public function triggerDescription(): string
    {
        return 'Starts the flow when someone joins the Notion workspace.';
    }

    /**
     * The default minutes between polls when used as a trigger.
     */
    public function triggerPollMinutes(): int
    {
        return 15;
    }

    /**
     * Oldest first.
     */
    public function triggerListsNewestFirst(): bool
    {
        return false;
    }
}
