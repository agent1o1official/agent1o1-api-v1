<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'kit_update_subscriber', category: 'kit')]
class KitUpdateSubscriberNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Update Subscriber';
    }

    public function description(): string
    {
        return 'Changes a subscriber\'s email, first name or custom fields. Only what is filled in changes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['subscriber'],
            'properties' => [
                ...$this->credentialFields(),
                'subscriber' => Field::text('Subscriber', 'Their email address or Kit id.', 'ada@example.com'),
                'new_email' => Field::text('New email'),
                'first_name' => Field::text('First name'),
                'fields' => Field::advanced(Field::json('Custom fields (JSON)', 'Fields by name, e.g. {"company": "Acme"}.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->subscriberId($context, $config);
        $body = [
            'email_address' => filled($config['new_email'] ?? null) ? $this->email($config, 'new_email') : null,
            'first_name' => filled($config['first_name'] ?? null) ? Cast::string($config['first_name']) : null,
            'fields' => $this->decoded($config['fields'] ?? null, 'The custom fields'),
        ];

        if (array_filter($body, fn (mixed $value): bool => $value !== null) === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        return $this->shapeSubscriber(Cast::array(data_get((array) $this->kit($context, $config, 'PUT', "/subscribers/{$id}", $body), 'subscriber') ?? []));
    }
}
