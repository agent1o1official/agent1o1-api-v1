<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_list_suppressions', category: 'postmark')]
class PostmarkListSuppressionsNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: List Suppressions';
    }

    public function description(): string
    {
        return 'Lists the addresses Postmark will not send to in a stream, and why.';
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
                'stream' => $this->streamField(),
                'reason' => Field::advanced(Field::select('Reason', ['any' => 'Any', 'HardBounce' => 'Hard bounce', 'SpamComplaint' => 'Spam complaint', 'ManualSuppression' => 'Added by hand'], null, 'any')),
                'email' => Field::advanced(Field::text('Email address')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $reason = Cast::string($config['reason'] ?? 'any');
        $found = (array) $this->postmark($context, $config, 'GET', '/message-streams/'.rawurlencode($this->stream($config)).'/suppressions/dump', query: ['SuppressionReason' => $reason === 'any' ? null : $reason, 'EmailAddress' => filled($config['email'] ?? null) ? trim(Cast::string($config['email'])) : null]);
        $suppressions = array_map(fn (array $row): array => ['email' => $row['EmailAddress'] ?? null, 'reason' => $row['SuppressionReason'] ?? null, 'origin' => $row['Origin'] ?? null, 'created_at' => $row['CreatedAt'] ?? null], array_values(array_filter((array) ($found['Suppressions'] ?? []), is_array(...))));

        return ['suppressions' => $suppressions, 'count' => count($suppressions)];
    }
}
