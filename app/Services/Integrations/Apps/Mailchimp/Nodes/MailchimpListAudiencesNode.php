<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_list_audiences', category: 'mailchimp')]
class MailchimpListAudiencesNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: List Audiences';
    }

    public function description(): string
    {
        return 'Lists the account\'s audiences with their member counts.';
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
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $lists = $this->listAll($context, $config, '/lists', 'lists', ['sort_field' => 'date_created', 'sort_dir' => 'DESC'], $this->limit($config, 50));

        return ['audiences' => array_map($this->shapeList(...), $lists), 'count' => count($lists)];
    }
}
