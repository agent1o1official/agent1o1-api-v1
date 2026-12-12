<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Concerns\UsesConnectedAccount;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/** A node of a made-up app, that echoes the access token it ran with. */
#[AsNode(type: 'acme_echo', category: 'acme')]
final class FakeAppNode implements DeclaresOutputSchema, Node
{
    use UsesConnectedAccount;

    /** Get the name people see. */
    public function name(): string
    {
        return 'Echo';
    }

    /** Get what it does. */
    public function description(): string
    {
        return 'Echo a message back.';
    }

    /**
     * Get the settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message'],
            'properties' => [...$this->credentialFields(), 'message' => Field::textarea('Message')],
        ];
    }

    /**
     * Get the output.
     *
     * @return array<string, mixed>
     */
    public function outputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['token' => ['type' => 'string']]];
    }

    /**
     * Echo the token and message.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     */
    public function execute(NodeContext $context, array $config): array
    {
        return ['token' => $this->accessToken($context, $config), 'message' => $config['message'] ?? null];
    }
}
