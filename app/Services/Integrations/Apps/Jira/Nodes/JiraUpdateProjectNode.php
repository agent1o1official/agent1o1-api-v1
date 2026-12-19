<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'jira_update_project', category: 'jira')]
class JiraUpdateProjectNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Update Project';
    }

    public function description(): string
    {
        return 'Changes a project\'s name, description, lead or link. Only the fields you fill in change.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'project' => Field::dynamic('Project', 'jira.projects', 'Pick a project, or give its key, e.g. APP.', 'APP'),
                'name' => Field::text('Name'),
                'description' => Field::textarea('Description'),
                'lead' => Field::dynamic('Lead', 'jira.users', 'Who leads it.', 'ada@acme.com'),
                'url' => Field::advanced(Field::text('Project link', 'A web address shown on the project.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $key = $this->projectKey($config);

        $body = array_filter([
            'name' => filled($config['name'] ?? null) ? Cast::string($config['name']) : null,
            'description' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'leadAccountId' => $this->resolveUser($context, $config, $config['lead'] ?? null),
            'url' => filled($config['url'] ?? null) ? Cast::string($config['url']) : null,
        ], fn (mixed $value): bool => $value !== null);

        if ($body === []) {
            throw new InvalidArgumentException('Fill in at least one field to change.');
        }

        return $this->shapeProject(Cast::array($this->request($context, $config, 'PUT', '/project/'.rawurlencode($key), ['expand' => 'description,lead'], $body)));
    }
}
