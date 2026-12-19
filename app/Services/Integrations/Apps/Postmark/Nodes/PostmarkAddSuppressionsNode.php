<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_add_suppressions', category: 'postmark')]
class PostmarkAddSuppressionsNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Suppress Addresses';
    }

    public function description(): string
    {
        return 'Stops Postmark sending to these addresses in a stream.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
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
        $found = (array) $this->postmark($context, $config, 'POST', '/message-streams/'.rawurlencode($this->stream($config)).'/suppressions', ['Suppressions' => array_map(fn (string $email): array => ['EmailAddress' => $email], $emails)]);

        return $this->suppressionResult(Cast::array($found), 'suppressed');
    }
}
