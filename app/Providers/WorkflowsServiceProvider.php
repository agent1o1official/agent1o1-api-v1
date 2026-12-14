<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Channels\SlackSteps;
use App\Services\Integrations\Credentials\CredentialUsage;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Triggers\TriggerTargets;
use App\Services\Workflows\RunWorkflowSlackStep;
use App\Services\Workflows\WorkflowCredentialUse;
use App\Services\Workflows\WorkflowOptions;
use App\Services\Workflows\WorkflowTriggerTarget;
use Illuminate\Support\ServiceProvider;

/** Let triggers and Slack workflow steps start workflows. */
final class WorkflowsServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->afterResolving(TriggerTargets::class, function (TriggerTargets $targets): void {
            $targets->register($this->app->make(WorkflowTriggerTarget::class));
        });

        $this->app->afterResolving(SlackSteps::class, function (SlackSteps $steps): void {
            $steps->register($this->app->make(RunWorkflowSlackStep::class));
        });

        $this->app->afterResolving(NodeRegistry::class, function (NodeRegistry $nodes): void {
            $nodes->registerOptions(WorkflowOptions::class);
        });

        $this->app->afterResolving(CredentialUsage::class, function (CredentialUsage $usage): void {
            $usage->register($this->app->make(WorkflowCredentialUse::class));
        });
    }
}
