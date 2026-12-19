<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Models\Agents\Agent;
use App\Models\Agents\AgentTool;
use App\Models\Auth\User;
use Illuminate\Support\Facades\DB;

/** Copy an agent's draft and tools into a new, unpublished agent. */
final readonly class DuplicateAgent
{
    public function __construct(private CreateAgent $create) {}

    /** Copy it, named as given or after the original. */
    public function handle(Agent $agent, ?User $user, ?string $name = null): Agent
    {
        return DB::transaction(function () use ($agent, $user, $name): Agent {
            $copy = $this->create->handle($agent->workspace, $user, $name ?? "{$agent->name} (copy)", $agent->only(['folder_id', 'description', 'instructions', 'model_catalog_id', 'model_source', 'autonomy', 'settings', 'test_mode', 'icon', 'color']));

            $agent->tools()->get()->each(fn (AgentTool $tool): AgentTool => $copy->tools()->create($tool->only(['kind', 'ref', 'config', 'exposed_fields', 'rule'])));

            return $copy;
        });
    }
}
