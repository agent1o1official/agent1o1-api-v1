<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Actions\Orb\CreateRule;
use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Exceptions\ApiException;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Save a rule the member asked for, letting Orb take one action without asking; saving it is itself always a decision. */
final readonly class AddRuleTool implements ActsWithEffect, Tool
{
    public const string NAME = 'add_rule';

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Saves a rule the person asked for, so you may take one of your actions (by its tool name) without asking them each time, optionally only to one destination or to certain recipients ("sam@acme.com" or "@acme.com" for anyone there). Only use it when they ask. Rules never cover payments, purchases, deletions or creating accounts.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $session = $this->session->loadMissing(['user', 'workspace']);

        if (! $session->user instanceof User) {
            return 'This chat has no member to save a rule for.';
        }

        try {
            $rule = resolve(CreateRule::class)->handle(
                $session->user,
                $session->workspace,
                $request->string('tool')->toString(),
                $request->string('description')->toString(),
                $request->filled('destination') ? $request->string('destination')->toString() : null,
                Cast::strings($request->array('recipients')),
            );
        } catch (ApiException $e) {
            return "Couldn't save the rule: {$e->getMessage()}";
        }

        return "Rule saved: {$rule->description}";
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'tool' => $schema->string()->required(),
            'description' => $schema->string()->required()->description('The rule in the person\'s words, e.g. "Add events to my work calendar without asking".'),
            'destination' => $schema->string(),
            'recipients' => $schema->array()->items($schema->string()),
        ];
    }

    /**
     * Saving a rule changes what Orb may do, so it always asks.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::External;
    }

    /**
     * Describe the rule for the member deciding on it.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        $tool = Cast::string($arguments['tool'] ?? '');
        $recipients = Cast::strings(is_array($arguments['recipients'] ?? null) ? $arguments['recipients'] : []);

        return new ActionPreview(
            title: "Let Orb use {$tool} without asking",
            summary: Cast::string($arguments['description'] ?? ''),
            destination: is_string($arguments['destination'] ?? null) ? $arguments['destination'] : null,
            recipients: $recipients,
        );
    }
}
