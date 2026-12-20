<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_list_member_tags', category: 'mailchimp')]
class MailchimpListMemberTagsNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: List Member Tags';
    }

    public function description(): string
    {
        return 'Lists the tags a person has.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'email'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->audienceField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $tags = array_values(array_filter((array) (data_get((array) $this->mailchimp($context, $config, 'GET', $this->memberPath($config).'/tags', query: ['count' => 1000]), 'tags') ?? []), is_array(...)));

        return ['tags' => array_map(fn (array $tag): string => Cast::string($tag['name']), $tags), 'count' => count($tags)];
    }
}
