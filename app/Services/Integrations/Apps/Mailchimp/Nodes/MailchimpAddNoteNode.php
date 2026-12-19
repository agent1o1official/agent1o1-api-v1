<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'mailchimp_add_note', category: 'mailchimp')]
class MailchimpAddNoteNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Add Note to Member';
    }

    public function description(): string
    {
        return 'Adds a note to a person\'s profile.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'email', 'note'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->audienceField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
                'note' => Field::textarea('Note', 'Up to 1000 characters.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $note = $this->requiredString($config, 'note', 'The note');

        if (mb_strlen($note) > 1000) {
            throw new InvalidArgumentException('A note is at most 1000 characters.');
        }

        $created = (array) $this->mailchimp($context, $config, 'POST', $this->memberPath($config).'/notes', ['note' => $note]);

        return ['id' => $created['id'] ?? null, 'note' => $created['note'] ?? $note, 'created_at' => $created['created_at'] ?? null, 'created_by' => $created['created_by'] ?? null];
    }
}
