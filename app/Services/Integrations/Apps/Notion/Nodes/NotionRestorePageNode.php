<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_restore_page', category: 'notion')]
class NotionRestorePageNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Restore Page';
    }

    public function description(): string
    {
        return 'Brings a page or database item back from the trash.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['page'],
            'properties' => [
                ...$this->credentialFields(),
                'page' => Field::text('Page', 'The link or id of the archived page.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapePage($this->patch($context, '/pages/'.$this->id($config, 'page', 'The page'), $config, ['archived' => false]));
    }
}
