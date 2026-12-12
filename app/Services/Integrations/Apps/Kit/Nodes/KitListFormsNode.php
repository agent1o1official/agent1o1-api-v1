<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_list_forms', category: 'kit')]
class KitListFormsNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: List Forms';
    }

    public function description(): string
    {
        return 'Lists the account\'s forms and landing pages.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'type' => Field::select('Kind', ['all' => 'All', 'embed' => 'Embedded forms', 'hosted' => 'Landing pages'], null, 'all'),
                'status' => Field::select('Status', ['active' => 'Active', 'archived' => 'Archived', 'trashed' => 'Trashed', 'all' => 'All'], null, 'active'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $type = Cast::string($config['type'] ?? 'all');
        $forms = $this->listAll($context, $config, '/forms', 'forms', ['type' => $type !== 'all' && $type !== '' ? $type : null, 'status' => $config['status'] ?? 'active'], 1000);

        return ['forms' => array_map(fn (array $form): array => ['id' => $form['id'] ?? null, 'name' => $form['name'] ?? null, 'type' => $form['type'] ?? null, 'format' => $form['format'] ?? null, 'embed_url' => $form['embed_url'] ?? null, 'archived' => $form['archived'] ?? false, 'created_at' => $form['created_at'] ?? null], $forms), 'count' => count($forms)];
    }
}
