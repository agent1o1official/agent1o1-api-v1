<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Models\Agents\Agent;
use App\Models\Agents\AgentVersion;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;

/** Put an earlier version back into the agent's draft, to edit or publish again; the published version is unchanged until then. */
final readonly class RestoreAgentVersion
{
    /**
     * Create a new action instance.
     */
    public function __construct(private RefreshAgentProfiles $profiles) {}

    /** Restore it; the accounts it answers on show the restored description. */
    public function handle(Agent $agent, AgentVersion $version): Agent
    {
        $snapshot = $version->snapshot;

        return DB::transaction(function () use ($agent, $snapshot): Agent {
            $agent->fill([
                'instructions' => is_string($snapshot['instructions'] ?? null) ? $snapshot['instructions'] : null,
                'model_catalog_id' => is_string($snapshot['model_catalog_id'] ?? null) ? $snapshot['model_catalog_id'] : null,
                'model_source' => is_array($snapshot['model_source'] ?? null) ? $snapshot['model_source'] : null,
                'autonomy' => Cast::string($snapshot['autonomy'] ?? 'ask'),
                'settings' => [...$agent->settings ?? [], ...Cast::array($snapshot['settings'] ?? [])],
                'description' => is_string($snapshot['description'] ?? null) ? $snapshot['description'] : $agent->description,
            ])->save();

            if ($agent->wasChanged('description')) {
                $this->profiles->handle($agent);
            }

            $agent->tools()->delete();

            foreach (Cast::rows($snapshot['tools'] ?? []) as $tool) {
                $agent->tools()->create([
                    'kind' => Cast::string($tool['kind'] ?? ''),
                    'ref' => Cast::string($tool['ref'] ?? ''),
                    'config' => is_array($tool['config'] ?? null) ? $tool['config'] : null,
                    'exposed_fields' => is_array($tool['exposed_fields'] ?? null) ? $tool['exposed_fields'] : null,
                    'rule' => is_array($tool['rule'] ?? null) ? $tool['rule'] : null,
                ]);
            }

            return $agent;
        });
    }
}
