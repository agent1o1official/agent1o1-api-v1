<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_activate_bounce', category: 'postmark')]
class PostmarkActivateBounceNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Reactivate Bounced Address';
    }

    public function description(): string
    {
        return 'Lets Postmark send to an address again after a bounce deactivated it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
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
        $result = (array) $this->postmark($context, $config, 'PUT', '/bounces/'.$this->pathPart($config, 'bounce_id', 'The bounce id').'/activate', []);

        return ['activated' => true, ...$this->shapeBounce(Cast::array($result['Bounce'] ?? []))];
    }
}
