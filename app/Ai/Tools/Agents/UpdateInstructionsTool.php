<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Models\Agents\Agent;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Let an agent rewrite its own draft instructions from what it learned; publishing still puts them live. */
final readonly class UpdateInstructionsTool implements ActsWithEffect, Tool
{
    public const string NAME = 'update_instructions';

    private const int MAX_CHARS = 50000;

    public function __construct(private Agent $agent) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Replaces your own saved instructions with a better version. Use it when they correct how you work or ask you to change for good. Give the complete new instructions, keeping every rule that still applies. A person publishes them before they go live.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $instructions = trim($request->string('instructions')->toString());

        if ($instructions === '' || mb_strlen($instructions) > self::MAX_CHARS) {
            return 'Give the complete new instructions, up to '.number_format(self::MAX_CHARS).' characters.';
        }

        $this->agent->update(['instructions' => $instructions]);

        return 'Saved to your draft. Tell them to publish it to put it live.';
    }

    /**
     * It changes something that lasts.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::Write;
    }

    /**
     * Show what would change.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        return new ActionPreview(title: "Change {$this->agent->name}'s instructions", summary: Cast::string($arguments['reason'] ?? ''), contentPreview: Cast::string($arguments['instructions'] ?? ''));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['instructions' => $schema->string()->required(), 'reason' => $schema->string()->required()->description('What changes and why, in one line.')];
    }
}
