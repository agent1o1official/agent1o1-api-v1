<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Airtable\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'airtable_list_comments', category: 'airtable')]
class AirtableListCommentsNode extends AbstractAirtableNode
{
    public function name(): string
    {
        return 'Airtable: List Comments';
    }

    public function description(): string
    {
        return 'Lists the comments on a record, newest first.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['base_id', 'table', 'record_id'],
            'properties' => [
                ...$this->credentialFields(),
                'base_id' => $this->baseField(),
                'table' => $this->tableField(),
                'record_id' => Field::text('Record', 'The record id (starts with rec), from a previous step.', 'recAbc123def456'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $found = $this->airtable($context, $config, 'GET', $this->tablePath($config).'/'.$this->recordId($config).'/comments', ['pageSize' => 100]);
        $comments = array_values(array_filter((array) ($found['comments'] ?? []), is_array(...)));

        return ['comments' => array_map(fn (array $comment): array => ['id' => $comment['id'] ?? null, 'text' => $comment['text'] ?? null, 'author' => data_get($comment, 'author.email'), 'created_at' => $comment['createdTime'] ?? null], $comments), 'count' => count($comments)];
    }
}
