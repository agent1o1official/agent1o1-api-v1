<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_create_tag', category: 'activecampaign')]
class ActiveCampaignCreateTagNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: Create Tag';
    }

    public function description(): string
    {
        return 'Creates a contact tag.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'customer'),
                'description' => Field::advanced(Field::text('Description')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $name = $this->requiredString($config, 'name', 'The name');
        $tag = (array) (data_get((array) $this->ac($context, $config, 'POST', '/tags', ['tag' => ['tag' => $name, 'tagType' => 'contact', 'description' => Cast::string($config['description'] ?? '')]]), 'tag') ?? []);

        return ['id' => isset($tag['id']) ? Cast::int($tag['id']) : null, 'name' => $tag['tag'] ?? $name];
    }
}
