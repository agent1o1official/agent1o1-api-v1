<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_get_bounce', category: 'postmark')]
class PostmarkGetBounceNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Get Bounce';
    }

    public function description(): string
    {
        return 'Reads one bounce.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['bounce_id'],
            'properties' => [
                ...$this->credentialFields(),
                'bounce_id' => Field::text('Bounce id'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeBounce(Cast::array($this->postmark($context, $config, 'GET', '/bounces/'.$this->pathPart($config, 'bounce_id', 'The bounce id'))));
    }
}
