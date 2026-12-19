<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Events\Agents\AgentVersionPublished;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentVersion;
use App\Models\Auth\User;
use App\Services\Agents\Versions\AgentSnapshots;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;

/** Publish an agent's draft as its next numbered version, which triggers and channels then run. */
final readonly class PublishAgentVersion
{
    public function __construct(private AgentSnapshots $snapshots) {}

    /** Publish it. */
    public function handle(Agent $agent, ?User $user = null, ?string $note = null): AgentVersion
    {
        $published = DB::transaction(function () use ($agent, $user, $note): AgentVersion {
            Agent::query()->whereKey($agent->id)->lockForUpdate()->first();

            $version = $agent->versions()->create([
                'version' => Cast::int($agent->versions()->max('version')) + 1,
                'snapshot' => $this->snapshots->draft($agent),
                'note' => $note,
                'published_by' => $user?->id,
            ]);

            $agent->forceFill(['current_version_id' => $version->id])->save();

            return $version;
        });

        event(new AgentVersionPublished($published, $user));

        return $published;
    }
}
