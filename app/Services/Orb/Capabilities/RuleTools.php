<?php

declare(strict_types=1);

namespace App\Services\Orb\Capabilities;

use App\Ai\Tools\Orb\AddRuleTool;
use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Orb\RuleTool;
use App\Enums\Integrations\ActionEffect;
use App\Models\Auth\User;
use App\Models\Orb\Rule;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Orb\Decisions\ActionClassifier;
use App\Services\Orb\OrbHost;
use App\Services\Runtime\Tools\ToolRegistry;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\ToolNameResolver;

/**
 * The actions a member's rules can cover: every tool Orb would have in an ordinary chat that is screened before it runs.
 *
 * The rest run without asking, so a rule would change nothing.
 */
final readonly class RuleTools
{
    /**
     * Create a new service instance.
     */
    public function __construct(
        private ToolRegistry $tools,
        private OrbHost $host,
        private NodeRegistry $nodes,
        private ActionClassifier $classifier,
    ) {}

    /**
     * Get the actions, each with the member's rules for it.
     *
     * @return list<RuleTool>
     */
    public function available(Workspace $workspace, User $user): array
    {
        $rules = Rule::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->oldest()->get();

        return array_map(function (Tool&ActsWithEffect $tool) use ($rules): RuleTool {
            $name = ToolNameResolver::resolve($tool);
            $effect = $tool->effect([]);
            $node = $this->nodes->descriptor($name);
            $own = $rules->where('tool', $name);
            $everywhere = $own->first(fn (Rule $rule): bool => $rule->destination === null && ($rule->recipients ?? []) === []);

            return new RuleTool(
                name: $name,
                description: (string) $tool->description(),
                app: $node?->category,
                title: $node?->name,
                effect: $effect,
                canAllow: $name !== AddRuleTool::NAME && $this->classifier->categories($name, $effect) === [],
                rule: $everywhere instanceof Rule ? $everywhere : null,
                narrowerRules: $own->count() - ($everywhere instanceof Rule ? 1 : 0),
            );
        }, $this->screened($workspace, $user));
    }

    /**
     * Get what each action does, keyed by its name.
     *
     * @return array<string, ActionEffect>
     */
    public function effects(Workspace $workspace, User $user): array
    {
        $effects = [];

        foreach ($this->screened($workspace, $user) as $tool) {
            $effects[ToolNameResolver::resolve($tool)] = $tool->effect([]);
        }

        return $effects;
    }

    /**
     * Get the tools Orb would have in a new ordinary chat that are screened before they run.
     *
     * @return list<Tool&ActsWithEffect>
     */
    private function screened(Workspace $workspace, User $user): array
    {
        $session = new Session(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'host' => OrbHost::KEY, 'host_id' => null, 'parent_session_id' => null]);
        $session->setRelation('workspace', $workspace)->setRelation('user', $user);
        $turn = new Turn;
        $turn->setRelation('session', $session);

        return array_values(array_filter($this->tools->forTurn($turn, $this->host), fn (Tool $tool): bool => $tool instanceof ActsWithEffect));
    }
}
