<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'linear_update_status_update', category: 'linear')]
class LinearUpdateStatusUpdateNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Update Project Update';
    }

    public function description(): string
    {
        return 'Edits the text or health of a project status update.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['update_id'],
            'properties' => [
                ...$this->credentialFields(),
                'update_id' => Field::text('Update id', 'The "id" of an update from List Project Updates or Create Project Update.'),
                'body' => Field::textarea('Update', 'The new text. Markdown is supported.'),
                'health' => Field::select('Health', ['onTrack' => 'On track', 'atRisk' => 'At risk', 'offTrack' => 'Off track']),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $input = array_filter([
            'body' => filled($config['body'] ?? null) ? Cast::string($config['body']) : null,
            'health' => filled($config['health'] ?? null) ? Cast::string($config['health']) : null,
        ], fn (mixed $value): bool => $value !== null);

        if ($input === []) {
            throw new InvalidArgumentException('Fill in at least one field to change.');
        }

        $data = $this->graphql($context, $config, 'mutation($id: String!, $input: ProjectUpdateUpdateInput!) { projectUpdateUpdate(id: $id, input: $input) { success projectUpdate { '.self::STATUS_UPDATE_FIELDS.' } } }', ['id' => $this->requiredString($config, 'update_id', 'The update id'), 'input' => $input]);
        $this->assertSucceeded($data, 'projectUpdateUpdate', 'update the project update');

        return $this->shapeStatusUpdate(Cast::array(data_get($data, 'projectUpdateUpdate.projectUpdate')));
    }
}
