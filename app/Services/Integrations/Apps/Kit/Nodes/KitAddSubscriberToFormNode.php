<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_add_subscriber_to_form', category: 'kit')]
class KitAddSubscriberToFormNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Add Subscriber to Form';
    }

    public function description(): string
    {
        return 'Signs a subscriber up through a form, as if they had submitted it (so its welcome flow runs).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['form_id', 'subscriber'],
            'properties' => [
                ...$this->credentialFields(),
                'form_id' => Field::dynamic('Form', 'kit.forms', 'Pick a form.', 'Newsletter signup', type: 'integer'),
                'subscriber' => Field::text('Subscriber', 'Their email address or Kit id.', 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $form = $this->numericId($config, 'form_id', 'The form');
        $value = trim(Cast::string($config['subscriber'] ?? ''));

        if (ctype_digit($value)) {
            $this->kit($context, $config, 'POST', "/forms/{$form}/subscribers/{$value}");
        } else {
            $this->kit($context, $config, 'POST', "/forms/{$form}/subscribers", ['email_address' => $this->email($config, 'subscriber')]);
        }

        return ['added' => true, 'form_id' => $form, 'subscriber' => $value];
    }
}
