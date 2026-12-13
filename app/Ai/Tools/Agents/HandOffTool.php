<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Actions\Agents\HandOff;
use App\Models\Agents\AgentConversation;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Hand the customer to the agent's owner when it can't or shouldn't handle them itself. */
final readonly class HandOffTool implements Tool
{
    public const string NAME = 'hand_off_to_owner';

    public function __construct(private AgentConversation $conversation) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Hands this customer to a person on the team, who takes over the conversation. Use it when they ask for a person, when you can\'t help, or when what they need is beyond what you may do. Afterwards tell the customer someone will get back to them, and stop answering.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $new = resolve(HandOff::class)->handle($this->conversation, $request->string('reason')->toString(), $request->string('summary')->toString());

        return $new ? 'Handed off. Tell the customer briefly that a person will get back to them here.' : 'A person already has this conversation.';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'reason' => $schema->string()->required()->description('Why a person is needed, in one line.'),
            'summary' => $schema->string()->required()->description('What the customer wants and what you already know, so the person needn\'t ask again.'),
        ];
    }
}
