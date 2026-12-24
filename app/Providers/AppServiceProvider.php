<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\Artifacts\HoldsFiles;
use App\Enums\Billing\PlanLimit;
use App\Listeners\Ai\ConsumeFallbackAllowance;
use App\Models\Admin\AdminRecommendation;
use App\Models\Admin\AlertEvent;
use App\Models\Admin\AlertRule;
use App\Models\Admin\Backup;
use App\Models\Admin\BroadcastCampaign;
use App\Models\Admin\BroadcastRecipient;
use App\Models\Admin\Forecast;
use App\Models\Admin\OperationsTask;
use App\Models\Admin\OperationsTaskEntry;
use App\Models\Admin\ProviderListing;
use App\Models\Admin\ProviderModelImport;
use App\Models\Admin\ProviderModelImportRule;
use App\Models\Admin\ProviderModelPriceChange;
use App\Models\Admin\ProviderModelSavedFilter;
use App\Models\Admin\ProviderModelSync;
use App\Models\Admin\RevenueDailySnapshot;
use App\Models\Admin\ScheduledCommandRun;
use App\Models\Admin\SetupSync;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminAccountNote;
use App\Models\Admin\SuperAdminAccountTag;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Admin\SuperAdminLoginEvent;
use App\Models\Admin\SuperAdminToken;
use App\Models\Admin\SystemHealthSnapshot;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentDeployment;
use App\Models\Agents\AgentEvalCase;
use App\Models\Agents\AgentEvalResult;
use App\Models\Agents\AgentEvalRun;
use App\Models\Agents\AgentEvalSuite;
use App\Models\Agents\AgentPlaceChoice;
use App\Models\Agents\AgentPlan;
use App\Models\Agents\AgentPolicy;
use App\Models\Agents\AgentReflection;
use App\Models\Agents\AgentReflectionRun;
use App\Models\Agents\AgentReflectionSettings;
use App\Models\Agents\AgentScore;
use App\Models\Agents\AgentScoringSettings;
use App\Models\Agents\AgentTool;
use App\Models\Agents\AgentVersion;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\AiEndpoint;
use App\Models\Ai\AiProviderConnectState;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\AiProviderPause;
use App\Models\Ai\AiProviderSetting;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelPriceVersion;
use App\Models\Ai\ModelRoute;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Ai\WorkspaceModelPreference;
use App\Models\Ai\WorkspaceModelSettings;
use App\Models\Approvals\Approval;
use App\Models\Artifacts\Artifact;
use App\Models\Artifacts\ArtifactShare;
use App\Models\Auth\ApiKey;
use App\Models\Auth\AuthEventLog;
use App\Models\Auth\DataExport;
use App\Models\Auth\SocialAccount;
use App\Models\Auth\User;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\BillingSetting;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\CreditGrantAllocation;
use App\Models\Billing\CreditHold;
use App\Models\Billing\CreditPack;
use App\Models\Billing\CreditPackDefinition;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\Experiment;
use App\Models\Billing\ExperimentAssignment;
use App\Models\Billing\FreeCreditClaim;
use App\Models\Billing\OverageInvoice;
use App\Models\Billing\PaymentReversal;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\PlanPriceHistory;
use App\Models\Billing\PricingCoupon;
use App\Models\Billing\ProcessedWebhookEvent;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralBlockedDomain;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralReward;
use App\Models\Billing\ReferralRule;
use App\Models\Billing\ReferralVisit;
use App\Models\Billing\ReferralVisitDay;
use App\Models\Billing\Subscription;
use App\Models\Billing\SubscriptionCancellation;
use App\Models\Billing\TrialClaim;
use App\Models\Billing\UsagePeriod;
use App\Models\Billing\WebhookFailure;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelBetaWorkspace;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use App\Models\Channels\ChannelInterest;
use App\Models\Channels\ChannelMessage;
use App\Models\Channels\ChannelSetting;
use App\Models\Channels\ChannelStatusChange;
use App\Models\Channels\Device;
use App\Models\Channels\SlackWorkflowStep;
use App\Models\Integrations\CatalogFunction;
use App\Models\Integrations\CatalogNodeOverride;
use App\Models\Integrations\CatalogVendor;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\CustomNode;
use App\Models\Integrations\NodeCategory;
use App\Models\Integrations\OAuthConnectorState;
use App\Models\Integrations\Secret;
use App\Models\Integrations\WorkspaceDataEntry;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Notifications\AccountNotificationPreference;
use App\Models\Notifications\Announcement;
use App\Models\Notifications\AnnouncementDismissal;
use App\Models\Notifications\ChangelogEntry;
use App\Models\Notifications\ChangelogRead;
use App\Models\Notifications\InboxNotification;
use App\Models\Notifications\MailDelivery;
use App\Models\Notifications\NotificationChannel;
use App\Models\Notifications\NotificationDelivery;
use App\Models\Notifications\NotificationDigestItem;
use App\Models\Notifications\NotificationPreference;
use App\Models\Notifications\NotificationRoute;
use App\Models\Orb\Inbox as OrbInbox;
use App\Models\Orb\InboxLabel;
use App\Models\Orb\InboxMessage;
use App\Models\Orb\MeetingPrep;
use App\Models\Orb\Message as OrbMessage;
use App\Models\Orb\MessageFeedback;
use App\Models\Orb\OrbSettings;
use App\Models\Orb\ReplyWatch;
use App\Models\Orb\Rule as OrbRule;
use App\Models\Orb\StyleRevision;
use App\Models\Orb\Task as OrbTask;
use App\Models\Orb\TaskStep as OrbTaskStep;
use App\Models\Orb\Thread as OrbThread;
use App\Models\Pages\Page;
use App\Models\Pages\PageComment;
use App\Models\Pages\PageEvent;
use App\Models\Pages\PageGeneration;
use App\Models\Pages\PageSection;
use App\Models\Pages\PageSubmission;
use App\Models\Pages\PageVersion;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Runs\RunShare;
use App\Models\Runtime\Memory as RuntimeMemory;
use App\Models\Runtime\Message as RuntimeMessage;
use App\Models\Runtime\Sandbox as RuntimeSandbox;
use App\Models\Runtime\Session as RuntimeSession;
use App\Models\Runtime\SubagentTask as RuntimeSubagentTask;
use App\Models\Runtime\ToolCall as RuntimeToolCall;
use App\Models\Runtime\Turn as RuntimeTurn;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillReference;
use App\Models\Skills\SkillScript;
use App\Models\Skills\SkillSource;
use App\Models\Templates\Template;
use App\Models\Templates\TemplateCollection;
use App\Models\Templates\TemplateCollectionItem;
use App\Models\Triggers\ProviderEvent;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerEvent;
use App\Models\Triggers\TriggerSubscription;
use App\Models\Workflows\Folder;
use App\Models\Workflows\Tag;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowBuilderDraftVersion;
use App\Models\Workflows\WorkflowBuilderMessage;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workflows\WorkflowEdge;
use App\Models\Workflows\WorkflowNode;
use App\Models\Workflows\WorkflowPublishRequest;
use App\Models\Workflows\WorkflowVersion;
use App\Models\Workspaces\AuditLog;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceInvitation;
use App\Models\Workspaces\WorkspaceMember;
use App\Models\Workspaces\WorkspaceTransfer;
use App\Services\Ai\Http\RetriesProviderConnections;
use App\Services\Auth\AccountPersonalData;
use App\Services\Auth\PersonalData;
use App\Services\Auth\Tokens\OneTimeCodeGrant;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\Guardrails\CostGuard;
use App\Services\Billing\PlanLimits;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Knowledge\KnowledgePersonalData;
use App\Services\Notifications\NotificationPersonalData;
use App\Services\Orb\OrbFileHolder;
use App\Services\Realtime\ResilientBroadcastManager;
use App\Services\Runtime\RuntimeFileHolder;
use App\Services\Workflows\BuilderFileHolder;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonInterval;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Auth\Notifications\VerifyEmail as VerifyEmailNotification;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Ai\Events\AgentFailedOver;
use Laravel\Passport\Bridge\RefreshTokenRepository;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->tag([RuntimeFileHolder::class, OrbFileHolder::class, BuilderFileHolder::class], HoldsFiles::class);

        $this->app->afterResolving(PersonalData::class, function (PersonalData $data): void {
            $data->register($this->app->make(AccountPersonalData::class));
            $data->register($this->app->make(NotificationPersonalData::class));
            $data->register($this->app->make(KnowledgePersonalData::class));
        });

        $this->app->extend(BroadcastManager::class, fn (BroadcastManager $manager, Application $app): BroadcastManager => new ResilientBroadcastManager($app));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureModels();
        $this->configureDatabase();
        $this->configureDates();
        $this->configurePassport();
        $this->configureRateLimits();
        $this->configurePasswords();
        $this->configureSpendLimits();
        $this->configurePlanLimits();
        $this->configureBillingSettings();
        $this->configureDevProcesses();
        Http::globalMiddleware(RetriesProviderConnections::middleware());
        Event::listen(AgentFailedOver::class, ConsumeFallbackAllowance::class);
    }

    /**
     * Have the local queue worker take the workflow queues too, or runs never move.
     */
    private function configureDevProcesses(): void
    {
        DevCommands::artisan('queue:listen --tries=1 --timeout=0 --queue=workflows-dispatch,workflows-execute,default', 'queue');
    }

    /**
     * Count the limited things the areas below Billing's reach own.
     */
    private function configurePlanLimits(): void
    {
        $this->app->make(PlanLimits::class)->countUsing(PlanLimit::Agents, fn (Workspace $workspace): int => Agent::query()->where('workspace_id', $workspace->id)->count());
        $this->app->make(PlanLimits::class)->countUsing(PlanLimit::Pages, fn (Workspace $workspace): int => Page::query()->where('workspace_id', $workspace->id)->count());
        $this->app->make(PlanLimits::class)->countUsing(PlanLimit::Workflows, fn (Workspace $workspace): int => Workflow::query()->where('workspace_id', $workspace->id)->visible()->count());
        $this->app->make(PlanLimits::class)->countUsing(PlanLimit::ActiveTriggers, fn (Workspace $workspace): int => Trigger::query()->where('workspace_id', $workspace->id)->where('is_active', true)->count());
    }

    /**
     * Make Eloquent strict outside production and store short morph names instead of class names.
     */
    private function configureModels(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Relation::enforceMorphMap([
            'user' => User::class,
            'auth_event' => AuthEventLog::class,
            'social_account' => SocialAccount::class,
            'workspace' => Workspace::class,
            'workspace_member' => WorkspaceMember::class,
            'workspace_invitation' => WorkspaceInvitation::class,
            'workspace_transfer' => WorkspaceTransfer::class,
            'audit_log' => AuditLog::class,
            'api_key' => ApiKey::class,
            'plan' => Plan::class,
            'subscription' => Subscription::class,
            'billing_customer' => BillingCustomer::class,
            'usage_period' => UsagePeriod::class,
            'credit_grant' => CreditGrant::class,
            'credit_transaction' => CreditTransaction::class,
            'credit_grant_allocation' => CreditGrantAllocation::class,
            'processed_webhook_event' => ProcessedWebhookEvent::class,
            'payment_reversal' => PaymentReversal::class,
            'credit_pack_definition' => CreditPackDefinition::class,
            'credit_pack' => CreditPack::class,
            'plan_grant' => PlanGrant::class,
            'overage_invoice' => OverageInvoice::class,
            'subscription_cancellation' => SubscriptionCancellation::class,
            'free_credit_claim' => FreeCreditClaim::class,
            'trial_claim' => TrialClaim::class,
            'credit_hold' => CreditHold::class,
            'data_export' => DataExport::class,
            'agent_place_choice' => AgentPlaceChoice::class,
            'orb_reply_watch' => ReplyWatch::class,
            'referral_blocked_domain' => ReferralBlockedDomain::class,
            'agent_score' => AgentScore::class,
            'agent_scoring_settings' => AgentScoringSettings::class,
            'agent_plan' => AgentPlan::class,
            'agent_policy' => AgentPolicy::class,
            'inbox_notification' => InboxNotification::class,
            'notification_digest_item' => NotificationDigestItem::class,
            'notification_preference' => NotificationPreference::class,
            'account_notification_preference' => AccountNotificationPreference::class,
            'notification_channel' => NotificationChannel::class,
            'notification_route' => NotificationRoute::class,
            'notification_delivery' => NotificationDelivery::class,
            'mail_delivery' => MailDelivery::class,
            'connector' => Connector::class,
            'connector_credential' => ConnectorCredential::class,
            'oauth_connector_state' => OAuthConnectorState::class,
            'secret' => Secret::class,
            'node_category' => NodeCategory::class,
            'custom_node' => CustomNode::class,
            'workspace_data_entry' => WorkspaceDataEntry::class,
            'model_catalog' => ModelCatalog::class,
            'model_route' => ModelRoute::class,
            'model_price' => ModelPrice::class,
            'model_price_version' => ModelPriceVersion::class,
            'ai_provider_credential' => AiProviderCredential::class,
            'ai_provider_setting' => AiProviderSetting::class,
            'ai_provider_connect_state' => AiProviderConnectState::class,
            'workspace_ai_key_policy' => WorkspaceAiKeyPolicy::class,
            'ai_provider_pause' => AiProviderPause::class,
            'ai_call_event' => AiCallEvent::class,
            'model_usage_daily' => ModelUsageDaily::class,
            'document_embedding' => DocumentEmbedding::class,
            'knowledge_source' => KnowledgeSource::class,
            'skill' => Skill::class,
            'skill_reference' => SkillReference::class,
            'skill_script' => SkillScript::class,
            'skill_source' => SkillSource::class,
            'run' => Run::class,
            'node_run' => NodeRun::class,
            'run_share' => RunShare::class,
            'approval' => Approval::class,
            'trigger' => Trigger::class,
            'workflow' => Workflow::class,
            'workflow_version' => WorkflowVersion::class,
            'workflow_publish_request' => WorkflowPublishRequest::class,
            'workflow_builder_session' => WorkflowBuilderSession::class,
            'workflow_builder_draft_version' => WorkflowBuilderDraftVersion::class,
            'workflow_builder_message' => WorkflowBuilderMessage::class,
            'runtime_session' => RuntimeSession::class,
            'runtime_message' => RuntimeMessage::class,
            'runtime_turn' => RuntimeTurn::class,
            'runtime_tool_call' => RuntimeToolCall::class,
            'runtime_memory' => RuntimeMemory::class,
            'runtime_subagent_task' => RuntimeSubagentTask::class,
            'runtime_sandbox' => RuntimeSandbox::class,
            'channel_account' => ChannelAccount::class,
            'channel_identity' => ChannelIdentity::class,
            'channel_conversation' => ChannelConversation::class,
            'channel_message' => ChannelMessage::class,
            'slack_workflow_step' => SlackWorkflowStep::class,
            'device' => Device::class,
            'artifact' => Artifact::class,
            'artifact_share' => ArtifactShare::class,
            'orb_thread' => OrbThread::class,
            'orb_message' => OrbMessage::class,
            'orb_task' => OrbTask::class,
            'orb_task_step' => OrbTaskStep::class,
            'orb_settings' => OrbSettings::class,
            'orb_rule' => OrbRule::class,
            'orb_style_revision' => StyleRevision::class,
            'orb_message_feedback' => MessageFeedback::class,
            'orb_meeting_prep' => MeetingPrep::class,
            'orb_inbox' => OrbInbox::class,
            'orb_inbox_label' => InboxLabel::class,
            'orb_inbox_message' => InboxMessage::class,
            'agent' => Agent::class,
            'agent_tool' => AgentTool::class,
            'agent_version' => AgentVersion::class,
            'agent_conversation' => AgentConversation::class,
            'agent_eval_suite' => AgentEvalSuite::class,
            'agent_eval_case' => AgentEvalCase::class,
            'agent_eval_run' => AgentEvalRun::class,
            'agent_eval_result' => AgentEvalResult::class,
            'agent_reflection_settings' => AgentReflectionSettings::class,
            'agent_reflection_run' => AgentReflectionRun::class,
            'agent_reflection' => AgentReflection::class,
            'agent_deployment' => AgentDeployment::class,
            'page' => Page::class,
            'page_version' => PageVersion::class,
            'page_section' => PageSection::class,
            'page_submission' => PageSubmission::class,
            'page_event' => PageEvent::class,
            'page_comment' => PageComment::class,
            'page_generation' => PageGeneration::class,
            'template' => Template::class,
            'template_collection' => TemplateCollection::class,
            'template_collection_item' => TemplateCollectionItem::class,
            'super_admin' => SuperAdmin::class,
            'super_admin_token' => SuperAdminToken::class,
            'super_admin_audit_log' => SuperAdminAuditLog::class,
            'super_admin_login_event' => SuperAdminLoginEvent::class,
            'super_admin_account_note' => SuperAdminAccountNote::class,
            'super_admin_account_tag' => SuperAdminAccountTag::class,
            'plan_price_history' => PlanPriceHistory::class,
            'billing_webhook_failure' => WebhookFailure::class,
            'pricing_coupon' => PricingCoupon::class,
            'billing_setting' => BillingSetting::class,
            'experiment_assignment' => ExperimentAssignment::class,
            'referral_reward' => ReferralReward::class,
            'referral' => Referral::class,
            'referral_code' => ReferralCode::class,
            'referral_visit' => ReferralVisit::class,
            'referral_visit_day' => ReferralVisitDay::class,
            'setup_sync' => SetupSync::class,
            'referral_rule' => ReferralRule::class,
            'referral_program' => ReferralProgram::class,
            'experiment' => Experiment::class,
            'catalog_node_override' => CatalogNodeOverride::class,
            'catalog_vendor' => CatalogVendor::class,
            'catalog_function' => CatalogFunction::class,
            'channel_interest' => ChannelInterest::class,
            'channel_beta_workspace' => ChannelBetaWorkspace::class,
            'channel_status_change' => ChannelStatusChange::class,
            'channel_setting' => ChannelSetting::class,
            'revenue_daily_snapshot' => RevenueDailySnapshot::class,
            'forecast' => Forecast::class,
            'scheduled_command_run' => ScheduledCommandRun::class,
            'system_health_snapshot' => SystemHealthSnapshot::class,
            'alert_rule' => AlertRule::class,
            'alert_event' => AlertEvent::class,
            'backup' => Backup::class,
            'operations_task' => OperationsTask::class,
            'operations_task_entry' => OperationsTaskEntry::class,
            'broadcast_campaign' => BroadcastCampaign::class,
            'broadcast_recipient' => BroadcastRecipient::class,
            'announcement' => Announcement::class,
            'announcement_dismissal' => AnnouncementDismissal::class,
            'changelog_entry' => ChangelogEntry::class,
            'changelog_read' => ChangelogRead::class,
            'admin_recommendation' => AdminRecommendation::class,
            'provider_model' => ProviderListing::class,
            'provider_model_import' => ProviderModelImport::class,
            'provider_model_import_rule' => ProviderModelImportRule::class,
            'provider_model_price_change' => ProviderModelPriceChange::class,
            'provider_model_saved_filter' => ProviderModelSavedFilter::class,
            'provider_model_sync' => ProviderModelSync::class,
            'workflow_node' => WorkflowNode::class,
            'workflow_edge' => WorkflowEdge::class,
            'folder' => Folder::class,
            'tag' => Tag::class,
            'trigger_event' => TriggerEvent::class,
            'trigger_subscription' => TriggerSubscription::class,
            'provider_watch' => ProviderWatch::class,
            'provider_event' => ProviderEvent::class,
            'ai_endpoint' => AiEndpoint::class,
            'workspace_model_settings' => WorkspaceModelSettings::class,
            'workspace_model_preference' => WorkspaceModelPreference::class,
        ]);
    }

    /**
     * Block migrate:fresh, db:wipe and other destructive commands in production.
     */
    private function configureDatabase(): void
    {
        DB::prohibitDestructiveCommands($this->app->isProduction());
    }

    /**
     * Use immutable dates everywhere.
     */
    private function configureDates(): void
    {
        Date::use(CarbonImmutable::class);
    }

    /**
     * Keep access tokens short-lived, let refresh tokens renew them, and turn on our own grants.
     */
    private function configurePassport(): void
    {
        Passport::tokensExpireIn(CarbonInterval::minutes(60));
        Passport::refreshTokensExpireIn(CarbonInterval::days(30));
        Passport::personalAccessTokensExpireIn(CarbonInterval::months(6));
        Passport::enablePasswordGrant();

        $this->app->resolving(AuthorizationServer::class, function (AuthorizationServer $server): void {
            $grant = new OneTimeCodeGrant;
            $grant->setRefreshTokenRepository($this->app->make(RefreshTokenRepository::class));
            $grant->setRefreshTokenTTL(Passport::refreshTokensExpireIn());

            $server->enableGrantType($grant, Passport::tokensExpireIn());
        });
    }

    /**
     * Ask for strong passwords, send reset links to the frontend, sign verification links, and word both emails in the product's voice.
     */
    private function configurePasswords(): void
    {
        Password::defaults(fn (): Password => Password::min(8)->mixedCase()->numbers()->symbols());

        ResetPasswordNotification::createUrlUsing(fn (mixed $user, string $token): string => $this->passwordResetUrl($user, $token));

        VerifyEmailNotification::createUrlUsing(fn (mixed $user): string => URL::temporarySignedRoute('internal.auth.verify-email', now()->addMinutes(60), [
            'id' => $user instanceof User ? $user->getKey() : null,
            'hash' => $user instanceof User ? hash('sha256', $user->getEmailForVerification()) : null,
        ]));

        VerifyEmailNotification::toMailUsing(function (mixed $user, string $url): MailMessage {
            $brand = config()->string('mail.brand.name');

            return (new MailMessage)
                ->subject("Verify your email for {$brand}")
                ->greeting("Welcome to {$brand}!")
                ->line('Please confirm this is your email address so we can finish setting up your account.')
                ->action('Verify email address', $url)
                ->line('This link expires in 60 minutes.')
                ->line("If you didn't create an account with {$brand}, you can safely ignore this email.");
        });

        ResetPasswordNotification::toMailUsing(function (mixed $user, string $token): MailMessage {
            $brand = config()->string('mail.brand.name');
            $expiresInMinutes = config()->integer('auth.passwords.'.config()->string('auth.defaults.passwords').'.expire', 60);

            return (new MailMessage)
                ->subject("Reset your {$brand} password")
                ->greeting('Reset your password')
                ->line("We received a request to reset the password for your {$brand} account.")
                ->action('Choose a new password', $this->passwordResetUrl($user, $token))
                ->line("This link expires in {$expiresInMinutes} minutes.")
                ->line("If you didn't ask to reset your password, you can ignore this email. Your password won't change.");
        });
    }

    /**
     * The frontend page where a user picks a new password.
     */
    private function passwordResetUrl(mixed $user, string $token): string
    {
        return config()->string('app.frontend_url').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user instanceof CanResetPassword ? $user->getEmailForPasswordReset() : null,
        ]);
    }

    /**
     * Limit sign-in endpoints per address and per email, and the public API per key.
     */
    private function configureRateLimits(): void
    {
        RateLimiter::for('trigger-hooks', fn (Request $request): Limit => Limit::perMinute(config()->integer('triggers.hook_rate_limit_per_minute'))->by(Cast::string($request->route('token')) ?: $request->ip()));
        RateLimiter::for('page-submissions', fn (Request $request): Limit => Limit::perMinute(10)->by('page-submit:'.Cast::string($request->route('token')).'|'.$request->ip()));
        RateLimiter::for('page-unlock', fn (Request $request): Limit => Limit::perMinute(5)->by('page-unlock:'.Cast::string($request->route('token')).'|'.$request->ip()));
        RateLimiter::for('page-reads', fn (Request $request): Limit => Limit::perMinute(120)->by('page-read:'.$request->ip()));
        RateLimiter::for('chat-page-reads', fn (Request $request): Limit => Limit::perMinute(120)->by('chat-read:'.$request->ip()));
        RateLimiter::for('chat-page-unlock', fn (Request $request): Limit => Limit::perMinute(5)->by('chat-unlock:'.Cast::string($request->route('slug')).'|'.$request->ip()));
        RateLimiter::for('chat-page-starts', fn (Request $request): array => [Limit::perMinute(5)->by('chat-start:'.Cast::string($request->route('slug')).'|'.$request->ip()), Limit::perDay(config()->integer('channels.web.starts_per_address_per_day'))->by('chat-start-day:'.Cast::string($request->route('slug')).'|'.$request->ip())]);
        RateLimiter::for('chat-page-messages', fn (Request $request): array => [Limit::perMinute(10)->by('chat-send:'.Cast::string($request->route('slug')).'|'.$request->ip()), Limit::perDay(config()->integer('channels.web.messages_per_address_per_day'))->by('chat-send-day:'.Cast::string($request->route('slug')).'|'.$request->ip())]);
        RateLimiter::for('changelog-reads', fn (Request $request): Limit => Limit::perMinute(60)->by('changelog-read:'.$request->ip()));
        RateLimiter::for('referral-claims', fn (Request $request): Limit => Limit::perMinute(5)->by('referral-claim:'.Cast::string($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('channel-hooks', fn (Request $request): Limit => Limit::perMinute($request->isMethod('GET') ? 60 : 600)->by('channel-hook:'.Cast::string(($account = $request->route('account')) instanceof Model ? $account->getKey() : ($account ?? 'platform')).'|'.$request->ip()));
        RateLimiter::for('referral-visits', fn (Request $request): Limit => Limit::perMinute(20)->by('referral-visit:'.$request->ip()));
        RateLimiter::for('workflow-builder-messages', fn (Request $request): Limit => Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('workflow-builder-assist', fn (Request $request): Limit => Limit::perMinute(20)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('model-trials', fn (Request $request): Limit => Limit::perMinute(6)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('ai-credential-checks', fn (Request $request): Limit => Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('inbox-switches', fn (Request $request): Limit => $request->boolean('enabled') ? Limit::perMinute(10)->by('inbox-switch:'.Cast::string($request->user()?->getAuthIdentifier() ?? $request->ip())) : Limit::none());

        RateLimiter::for('connector-tests', fn (Request $request): Limit => Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('public-api', function (Request $request): Limit {
            $apiKey = $request->attributes->get('api_key');

            return Limit::perMinute(60)->by($apiKey instanceof ApiKey ? 'api-key:'.$apiKey->id : 'ip:'.$request->ip());
        });

        RateLimiter::for('auth', fn (Request $request): array => array_filter([
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            is_string($request->input('email'))
                ? Limit::perMinute(5)->by('email:'.User::normalizeEmail($request->input('email')))
                : null,
        ]));
    }

    /**
     * Measure platform spend for the spend limits by what AI calls on the platform's keys cost, or the credits spent when more.
     */
    private function configureBillingSettings(): void
    {
        resolve(BillingSettings::class)->apply();
    }

    private function configureSpendLimits(): void
    {
        $this->app->afterResolving(CostGuard::class, function (CostGuard $guard): void {
            $guard->measurePlatformSpendUsing(fn (CarbonInterface $since): float => max(
                (float) AiCallEvent::query()->where('occurred_at', '>=', $since)->where('own_key', false)->sum('provider_cost_usd'),
                (int) CreditTransaction::query()->where('created_at', '>=', $since)->sum('credits') * config()->float('billing.credit_value_usd'),
            ));
        });
    }
}
