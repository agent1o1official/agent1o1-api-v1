<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_list_notes', category: 'mailchimp')]
class MailchimpListNotesNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: List Member Notes';
    }

    public function description(): string
    {
        return 'Lists the notes on a person\'s profile.';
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
        $notes = array_values(array_filter((array) (data_get((array) $this->mailchimp($context, $config, 'GET', $this->memberPath($config).'/notes', query: ['count' => 1000]), 'notes') ?? []), is_array(...)));

        return ['notes' => array_map(fn (array $note): array => ['id' => $note['id'] ?? null, 'note' => $note['note'] ?? null, 'created_at' => $note['created_at'] ?? null, 'created_by' => $note['created_by'] ?? null], $notes), 'count' => count($notes)];
    }
}
