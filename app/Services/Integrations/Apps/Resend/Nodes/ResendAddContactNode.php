<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Http;

#[AsNode(type: 'resend_add_contact', category: 'resend')]
class ResendAddContactNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: Add or Update Contact';
    }

    public function description(): string
    {
        return 'Adds a contact to an audience, or updates them if their email is already there. Safe to run twice.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['audience_id', 'email'],
            'properties' => [
                ...$this->credentialFields(),
                'audience_id' => $this->audienceField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
                'first_name' => Field::text('First name'),
                'last_name' => Field::text('Last name'),
                'unsubscribed' => Field::advanced(Field::select('Subscription', ['unchanged' => 'Leave as it is', 'subscribed' => 'Subscribed', 'unsubscribed' => 'Unsubscribed'], null, 'unchanged')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $audience = $this->pathPart($config, 'audience_id', 'The audience');
        $email = $this->email($config);
        $state = Cast::string($config['unsubscribed'] ?? 'unchanged');
        $fields = [
            'first_name' => filled($config['first_name'] ?? null) ? Cast::string($config['first_name']) : null,
            'last_name' => filled($config['last_name'] ?? null) ? Cast::string($config['last_name']) : null,
            'unsubscribed' => $state === 'unchanged' ? null : $state === 'unsubscribed',
        ];

        $existing = Http::withToken($this->accessToken($context, $config))->acceptJson()->timeout(30)->get('https://api.resend.com/audiences/'.$audience.'/contacts/'.rawurlencode($email));

        if ($existing->status() !== 404) {
            $this->assertOk($existing);
            $this->resend($context, $config, 'PATCH', '/audiences/'.$audience.'/contacts/'.rawurlencode($email), $fields);

            return ['id' => $existing->json('id'), 'email' => $email, 'created' => false];
        }

        $created = (array) $this->resend($context, $config, 'POST', '/audiences/'.$audience.'/contacts', ['email' => $email, ...$fields]);

        return ['id' => $created['id'] ?? null, 'email' => $email, 'created' => true];
    }
}
