<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Ai\Agents\Agents\AgentDraftAgent;
use App\Data\Ai\AiCallRequest;
use App\Models\Agents\Agent;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\AgentHost;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\StructuredAgentResponse;

/** Draft an agent from a description, for the member to review before saving. */
final readonly class DraftAgent
{
    public function __construct(private AiCalls $calls, private AgentHost $host, private CreditGate $creditGate) {}

    /**
     * Draft it.
     *
     * @return array{name: string, description: string, instructions: string, icon: string, color: string}
     */
    public function handle(Workspace $workspace, User $user, string $description, ?ModelCatalog $model): array
    {
        $this->creditGate->assertCanSpend($workspace);

        $draft = $this->calls->run(
            new AiCallRequest($workspace, 'agent_draft', userId: $user->id, model: $this->host->modelFor($workspace->id, $model?->id), reason: 'Agent draft'),
            fn (array $providers): StructuredAgentResponse => new AgentDraftAgent()->prompt($description, provider: $providers),
        )->result->toArray();

        $icon = Cast::string($draft['icon'] ?? '');
        $color = Cast::string($draft['color'] ?? '');

        return [
            'name' => Str::limit(Cast::string($draft['name'] ?? ''), 120, ''),
            'description' => Str::limit(Cast::string($draft['description'] ?? ''), 1000, ''),
            'instructions' => Str::limit(Cast::string($draft['instructions'] ?? ''), 50000, ''),
            'icon' => in_array($icon, Agent::ICONS, true) ? $icon : Agent::ICONS[0],
            'color' => in_array($color, Agent::COLORS, true) ? $color : Agent::COLORS[0],
        ];
    }
}
