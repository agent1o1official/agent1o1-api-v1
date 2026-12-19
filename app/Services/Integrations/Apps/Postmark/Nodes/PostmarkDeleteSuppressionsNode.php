<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_delete_suppressions', category: 'postmark')]
class PostmarkDeleteSuppressionsNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Remove Suppressions';
    }

    public function description(): string
    {
        return 'Lets Postmark send to these addresses again in a stream. A spam complaint can\'t be lifted this way.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['emails'],
            'properties' => [
                ...$this->credentialFields(),
                'emails' => Field::emails('Emails', 'Up to 50 addresses.'),
                'stream' => $this->streamField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $emails = $this->suppressionList($config);
        $found = (array) $this->postmark($context, $config, 'POST', '/message-streams/'.rawurlencode($this->stream($config)).'/suppressions/delete', ['Suppressions' => array_map(fn (string $email): array => ['EmailAddress' => $email], $emails)]);

        return $this->suppressionResult(Cast::array($found), 'removed');
    }
}
