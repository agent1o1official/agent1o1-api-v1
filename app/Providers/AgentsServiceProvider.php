<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\Artifacts\FindsFileChats;
use App\Services\Agents\AgentChannelDestination;
use App\Services\Agents\AgentCredentialUse;
use App\Services\Agents\AgentCreditUse;
use App\Services\Agents\AgentFileChats;
use App\Services\Agents\AgentHost;
use App\Services\Agents\AgentLinkPreview;
use App\Services\Agents\AgentPersonalData;
use App\Services\Agents\AgentTriggerTarget;
use App\Services\Agents\AskAgentSlackStep;
use App\Services\Agents\Nodes\AgentNode;
use App\Services\Agents\Nodes\AgentOptions;
use App\Services\Agents\Nodes\AiRouteToAgentNode;
use App\Services\Auth\PersonalData;
use App\Services\Channels\ChannelDestinations;
use App\Services\Channels\LinkPreviews;
use App\Services\Channels\SlackSteps;
use App\Services\Integrations\Credentials\CredentialUsage;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Triggers\TriggerTargets;
use App\Services\Workflows\Usage\CreditUseReporters;
use Illuminate\Support\ServiceProvider;

/** Put worker agents on Runtime as a host, on Triggers as something they start, and on Channels as where a deployed account's customers go. */
final class AgentsServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->bind(FindsFileChats::class, AgentFileChats::class);

        $this->app->afterResolving(LinkPreviews::class, function (LinkPreviews $previews): void {
            $previews->register($this->app->make(AgentLinkPreview::class));
        });

        $this->app->afterResolving(PersonalData::class, function (PersonalData $data): void {
            $data->register($this->app->make(AgentPersonalData::class));
        });

        $this->app->afterResolving(SessionHosts::class, function (SessionHosts $hosts): void {
            $hosts->register($this->app->make(AgentHost::class));
        });

        $this->app->afterResolving(ChannelDestinations::class, function (ChannelDestinations $destinations): void {
            $destinations->register($this->app->make(AgentChannelDestination::class));
        });

        $this->app->afterResolving(SlackSteps::class, function (SlackSteps $steps): void {
            $steps->register($this->app->make(AskAgentSlackStep::class));
        });

        $this->app->afterResolving(TriggerTargets::class, function (TriggerTargets $targets): void {
            $targets->register($this->app->make(AgentTriggerTarget::class));
        });

        $this->app->afterResolving(NodeRegistry::class, function (NodeRegistry $nodes): void {
            $nodes->register(AgentNode::class);
            $nodes->register(AiRouteToAgentNode::class);
            $nodes->registerOptions(AgentOptions::class);
        });

        $this->app->afterResolving(CreditUseReporters::class, function (CreditUseReporters $reporters): void {
            $reporters->register($this->app->make(AgentCreditUse::class));
        });

        $this->app->afterResolving(CredentialUsage::class, function (CredentialUsage $usage): void {
            $usage->register($this->app->make(AgentCredentialUse::class));
        });
    }
}
