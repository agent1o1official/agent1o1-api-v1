<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'mailchimp_remove_tags', category: 'mailchimp')]
class MailchimpRemoveTagsNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Remove Tags from Member';
    }

    public function description(): string
    {
        return 'Takes tags off a person.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'email', 'tags'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->audienceField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
                'tags' => Field::list('Tags', 'One or more tag names.', 'customer'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $tags = $this->csv($config['tags'] ?? null);

        if ($tags === []) {
            throw new InvalidArgumentException('Give at least one tag.');
        }

        $this->mailchimp($context, $config, 'POST', $this->memberPath($config).'/tags', ['tags' => array_map(fn (string $tag): array => ['name' => $tag, 'status' => 'inactive'], $tags)]);

        return ['untagged' => true, 'email' => $this->email($config), 'tags' => $tags];
    }
}
