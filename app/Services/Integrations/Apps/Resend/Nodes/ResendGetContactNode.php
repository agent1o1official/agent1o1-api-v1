<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Http;

#[AsNode(type: 'resend_get_contact', category: 'resend')]
class ResendGetContactNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: Get Contact';
    }

    public function description(): string
    {
        return 'Reads a contact by email or id. Says whether they exist.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['audience_id', 'contact'],
            'properties' => [
                ...$this->credentialFields(),
                'audience_id' => $this->audienceField(),
                'contact' => Field::text('Contact', 'Their email address or Resend id.', 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = Http::withToken($this->accessToken($context, $config))->acceptJson()->timeout(30)->get('https://api.resend.com/audiences/'.$this->pathPart($config, 'audience_id', 'The audience').'/contacts/'.$this->pathPart($config, 'contact', 'The contact'));

        if ($response->status() === 404) {
            return ['found' => false, 'contact' => trim(Cast::string($config['contact']))];
        }

        $this->assertOk($response);

        return [...$this->shapeContact(Cast::array($response->json())), 'found' => true];
    }
}
