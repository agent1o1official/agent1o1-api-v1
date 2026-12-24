<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Models\Agents\Agent;

/**
 * Change an agent, and present the accounts it answers on as its new self.
 */
final readonly class UpdateAgent
{
    /**
     * Create a new action instance.
     */
    public function __construct(private RefreshAgentProfiles $profiles) {}

    /**
     * Save the changes; settings given are merged into the ones it has.
     *
     * @param  array<string, mixed>  $changes
     */
    public function handle(Agent $agent, array $changes): Agent
    {
        if (is_array($changes['settings'] ?? null)) {
            $changes['settings'] = [...$agent->settings ?? [], ...$changes['settings']];
        }

        $agent->update($changes);

        if ($agent->wasChanged(['name', 'description'])) {
            $this->profiles->handle($agent);
        }

        return $agent;
    }
}
