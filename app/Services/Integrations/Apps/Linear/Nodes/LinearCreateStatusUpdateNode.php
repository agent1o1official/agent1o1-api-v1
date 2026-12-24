<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_create_status_update', category: 'linear')]
class LinearCreateStatusUpdateNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Create Project Update';
    }

    public function description(): string
    {
        return 'Posts a status update on a project, with its health.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project', 'body'],
            'properties' => [
                ...$this->credentialFields(),
                'project' => Field::dynamic('Project', 'linear.projects', 'Pick a project, or give its name or id.', 'Website relaunch'),
                'body' => Field::textarea('Update', 'What happened. Markdown is supported.'),
                'health' => Field::select('Health', ['onTrack' => 'On track', 'atRisk' => 'At risk', 'offTrack' => 'Off track'], default: 'onTrack'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $input = array_filter([
            'projectId' => $this->resolveId($context, $config, 'project', $this->requiredString($config, 'project', 'The project')),
            'body' => $this->requiredString($config, 'body', 'The update'),
            'health' => filled($config['health'] ?? null) ? Cast::string($config['health']) : null,
        ], fn (mixed $value): bool => $value !== null);

        $data = $this->graphql($context, $config, 'mutation($input: ProjectUpdateCreateInput!) { projectUpdateCreate(input: $input) { success projectUpdate { '.self::STATUS_UPDATE_FIELDS.' } } }', ['input' => $input]);
        $this->assertSucceeded($data, 'projectUpdateCreate', 'post the update');

        return $this->shapeStatusUpdate(Cast::array(data_get($data, 'projectUpdateCreate.projectUpdate')));
    }
}
