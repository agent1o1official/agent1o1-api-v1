<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Models\Agents\Agent;
use App\Models\Triggers\Trigger;
use App\Services\Agents\AgentTriggerTarget;
use Illuminate\Support\Facades\DB;

/** Move an agent to the trash and switch its triggers off; restoring it leaves them there to switch back on. */
final readonly class TrashAgent
{
    /** Trash it. */
    public function handle(Agent $agent): void
    {
        DB::transaction(function () use ($agent): void {
            Trigger::query()->where('workspace_id', $agent->workspace_id)->where('target_type', AgentTriggerTarget::TYPE)->where('target_id', $agent->id)->where('is_active', true)->get()
                ->each(fn (Trigger $trigger): bool => $trigger->update(['is_active' => false]));
            $agent->delete();
        });
    }
}
