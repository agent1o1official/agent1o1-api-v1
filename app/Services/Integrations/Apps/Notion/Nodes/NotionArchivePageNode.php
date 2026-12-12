<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_archive_page', category: 'notion')]
class NotionArchivePageNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Archive Page';
    }

    public function description(): string
    {
        return 'Moves a page or database item to the trash.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['page'],
            'properties' => [
                ...$this->credentialFields(),
                'page' => Field::dynamic('Page', 'notion.pages', 'Pick a page, or paste its link or id.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapePage($this->patch($context, '/pages/'.$this->id($config, 'page', 'The page'), $config, ['archived' => true]));
    }
}
