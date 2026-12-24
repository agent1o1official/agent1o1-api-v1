<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'linear_get_initiative', category: 'linear')]
class LinearGetInitiativeNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Get Initiative';
    }

    public function description(): string
    {
        return 'Gets one initiative, with the projects linked to it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['initiative'],
            'properties' => [
                ...$this->credentialFields(),
                'initiative' => Field::dynamic('Initiative', 'linear.initiatives', 'Pick an initiative, or give its name or id.', 'Grow EMEA'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->resolveId($context, $config, 'initiative', $this->requiredString($config, 'initiative', 'The initiative'));

        $initiative = $this->graphql($context, $config, 'query($id: String!) { initiative(id: $id) { '.self::INITIATIVE_FIELDS.' } }', ['id' => $id])['initiative'] ?? null;

        return is_array($initiative) ? $this->shapeInitiative(Cast::array($initiative)) : throw new RuntimeException('Linear has no such initiative.');
    }
}
