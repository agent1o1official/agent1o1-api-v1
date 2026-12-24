<?php

declare(strict_types=1);

namespace App\Console\Commands\Agents;

use App\Jobs\Agents\ReviewAgentJob;
use App\Models\Agents\AgentReflectionSettings;
use App\Models\Triggers\Trigger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Queue a review for every agent whose reflection schedule is due, moving its next time on first. */
#[Signature('agents:run-due-reflections')]
#[Description('Queue a review of recent conversations for every agent whose reflection schedule is due')]
final class RunDueReflectionsCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $queued = 0;

        $due = AgentReflectionSettings::query()
            ->where('enabled', true)
            ->where('next_run_at', '<=', now())
            ->whereHas('agent', fn (Builder $agents): Builder => $agents->whereHas('workspace', fn (Builder $workspaces): Builder => $workspaces->whereNull('suspended_at')));

        foreach ($due->lazyById(100) as $settings) {
            $settings->forceFill(['next_run_at' => Trigger::nextRunFor(['cron' => $settings->cron], now())])->saveQuietly();
            dispatch(new ReviewAgentJob($settings->agent_id));
            $queued++;
        }

        $this->components->info("{$queued} agent reviews queued.");

        return self::SUCCESS;
    }
}
