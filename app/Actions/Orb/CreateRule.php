<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Ai\Tools\Orb\AddRuleTool;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Orb\ActionCategory;
use App\Enums\Orb\RuleEffect;
use App\Exceptions\Orb\RuleRefused;
use App\Models\Auth\User;
use App\Models\Orb\Rule;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Capabilities\RuleTools;
use App\Services\Orb\Decisions\ActionClassifier;

/** Save a member's rule for one action: let it run, always ask, or never do it; rules that let an action run never cover payments and the like. */
final readonly class CreateRule
{
    /**
     * Create a new action instance.
     */
    public function __construct(
        private ActionClassifier $classifier,
        private RuleTools $ruleTools,
    ) {}

    /**
     * Save it.
     *
     * @param  list<string>  $recipients
     *
     * @throws RuleRefused
     */
    public function handle(User $user, Workspace $workspace, string $tool, string $description, ?string $destination = null, array $recipients = [], RuleEffect $effect = RuleEffect::Allow, ?ActionEffect $toolEffect = null): Rule
    {
        if ($tool === AddRuleTool::NAME && $effect === RuleEffect::Allow) {
            throw new RuleRefused('Adding rules always needs your decision.');
        }

        if ($effect === RuleEffect::Allow) {
            $toolEffect ??= $this->ruleTools->effects($workspace, $user)[$tool] ?? null;
        }

        $categories = $effect === RuleEffect::Allow ? $this->classifier->categories($tool, $toolEffect) : [];

        if ($categories !== []) {
            throw new RuleRefused('Rules never cover '.implode(' or ', array_map(fn (ActionCategory $category): string => $category->label(), $categories)).'.');
        }

        return Rule::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'tool' => $tool,
            'effect' => $effect,
            'destination' => $destination === null || trim($destination) === '' ? null : trim($destination),
            'recipients' => $recipients === [] ? null : array_map(trim(...), $recipients),
            'description' => $description,
        ]);
    }
}
