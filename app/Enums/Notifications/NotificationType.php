<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

use App\Data\Notifications\NotificationDefinition;
use App\Data\Notifications\NotificationGrouping;

/**
 * Every kind of notification a member can get: its definition and where following it leads.
 *
 * It drives preferences, which channels send it, the inbox, and the catalogue
 * the frontend builds its settings page and bell from. An area adds its
 * events here when it is built.
 */
enum NotificationType: string
{
    case MemberInvited = 'workspace.member_invited';
    case MemberJoined = 'workspace.member_joined';
    case MemberRemoved = 'workspace.member_removed';
    case MemberRoleChanged = 'workspace.member_role_changed';
    case OwnershipTransferred = 'workspace.ownership_transferred';
    case PlanPurchased = 'billing.plan_purchased';
    case CreditPackPurchased = 'billing.credit_pack_purchased';
    case SubscriptionCanceled = 'billing.subscription_canceled';
    case CreditsLow = 'billing.credits_low';
    case CreditsExhausted = 'billing.credits_exhausted';
    case PaymentFailed = 'billing.payment_failed';
    case PaymentRecovered = 'billing.payment_recovered';
    case SubscriptionRenewed = 'billing.subscription_renewed';
    case TrialEnding = 'billing.trial_ending';
    case PlanEnding = 'billing.plan_ending';
    case OverageCapReached = 'billing.overage_cap_reached';
    case RunFailed = 'run.failed';
    case ChannelPaused = 'channel.paused';
    case ChannelResumed = 'channel.resumed';
    case AccountNeedsReconnect = 'connector.needs_reconnect';
    case ChannelDisabled = 'integration.channel_disabled';
    case RunApprovalRequested = 'run.approval_requested';
    case AgentActionApprovalRequested = 'agent.action_approval_requested';
    case TriggerDisabled = 'trigger.disabled';
    case PublishReviewRequested = 'workflow.publish_review_requested';
    case PublishRequestDecided = 'workflow.publish_request_decided';
    case AgentEvalRegressed = 'agent.eval_regressed';
    case AgentReflectionsReady = 'agent.reflections_ready';
    case AgentReviewSkipped = 'agent.review_skipped';
    case AgentChatNeedsAttention = 'agent.chat_needs_attention';
    case AgentReportReady = 'agent.report_ready';
    case AiProviderCredentialInvalid = 'ai.provider_credential_invalid';
    case AiProviderAvailabilityChanged = 'ai.provider_availability_changed';
    case ChannelAvailable = 'channel.available';
    case DataExportReady = 'auth.data_export_ready';
    case SecurityAlert = 'auth.security_alert';
    case ReferralJoined = 'referral.joined';
    case ReferralRewardGranted = 'referral.reward_granted';
    case ReferralMilestoneReached = 'referral.milestone_reached';
    case OrbBriefReady = 'orb.brief_ready';
    case OrbMeetingBriefReady = 'orb.meeting_brief_ready';
    case OrbFollowUpDue = 'orb.follow_up_due';
    case PlatformMessage = 'admin.message';
    case ProductNews = 'admin.product_news';

    /** Get the label people see. */
    public function label(): string
    {
        return match ($this) {
            self::MemberInvited => 'Someone was invited',
            self::MemberJoined => 'Someone joined',
            self::MemberRemoved => 'Someone was removed',
            self::MemberRoleChanged => "Someone's role changed",
            self::OwnershipTransferred => 'The workspace has a new owner',
            self::PlanPurchased => 'Plan purchased',
            self::CreditPackPurchased => 'Credits purchased',
            self::SubscriptionCanceled => 'Subscription cancelled',
            self::CreditsLow => 'Credits running low',
            self::CreditsExhausted => 'Out of credits',
            self::PaymentFailed => 'A payment failed',
            self::PaymentRecovered => 'A failed payment went through',
            self::SubscriptionRenewed => 'Subscription renewed',
            self::TrialEnding => 'Trial ending soon',
            self::PlanEnding => 'Paid plan ending soon',
            self::OverageCapReached => 'Overage limit reached',
            self::RunFailed => 'A run failed',
            self::ChannelPaused => 'A channel you use is paused',
            self::ChannelResumed => 'A paused channel is back',
            self::AccountNeedsReconnect => 'A connected account needs reconnecting',
            self::ChannelDisabled => 'A notification channel was switched off',
            self::RunApprovalRequested => 'Run approval requested',
            self::AgentActionApprovalRequested => 'Agent action needs approval',
            self::TriggerDisabled => 'Trigger switched off',
            self::PublishReviewRequested => 'Workflow change needs review',
            self::PublishRequestDecided => 'Workflow change reviewed',
            self::AgentEvalRegressed => 'An agent did worse in its tests',
            self::AgentReflectionsReady => 'An agent suggested improvements',
            self::AgentReviewSkipped => 'An agent skipped its review',
            self::AgentChatNeedsAttention => 'A chat with an agent needs attention',
            self::AgentReportReady => 'A scheduled agent report',
            self::AiProviderCredentialInvalid => 'An AI provider key stopped working',
            self::AiProviderAvailabilityChanged => 'AI provider keys are paused or back',
            self::ChannelAvailable => 'A channel you asked about opened',
            self::DataExportReady => 'Your data export is ready',
            self::SecurityAlert => 'Security alerts',
            self::ReferralJoined => 'Someone joins with your link',
            self::ReferralRewardGranted => 'You earn a referral reward',
            self::ReferralMilestoneReached => 'You reach a referral milestone',
            self::OrbBriefReady => 'Your daily brief is ready',
            self::OrbMeetingBriefReady => 'A meeting brief is ready',
            self::OrbFollowUpDue => 'A follow-up reminder',
            self::PlatformMessage => 'Messages from the team',
            self::ProductNews => 'Product news and offers',
        };
    }

    /** Get the event's category, severity, defaults and grouping. */
    public function definition(): NotificationDefinition
    {
        return match ($this) {
            self::MemberInvited, self::MemberRemoved, self::MemberRoleChanged => new NotificationDefinition(
                category: NotificationCategory::Workspace,
                severity: NotificationSeverity::Info,
                actionLabel: 'Open members',
            ),
            self::MemberJoined => new NotificationDefinition(
                category: NotificationCategory::Workspace,
                severity: NotificationSeverity::Success,
                actionLabel: 'Open members',
            ),
            self::OwnershipTransferred => new NotificationDefinition(
                category: NotificationCategory::Workspace,
                severity: NotificationSeverity::Warning,
                defaultEmail: true,
                mandatory: true,
                actionLabel: 'Open members',
            ),
            self::PlanPurchased, self::CreditPackPurchased => new NotificationDefinition(
                category: NotificationCategory::Billing,
                severity: NotificationSeverity::Success,
                actionLabel: 'Open billing',
            ),
            self::SubscriptionCanceled => new NotificationDefinition(
                category: NotificationCategory::Billing,
                severity: NotificationSeverity::Warning,
                actionLabel: 'View plans',
            ),
            self::CreditsLow => new NotificationDefinition(
                category: NotificationCategory::Billing,
                severity: NotificationSeverity::Warning,
                defaultEmail: true,
                grouping: new NotificationGrouping(windowMinutes: 24 * 60),
                actionLabel: 'Top up credits',
            ),
            self::CreditsExhausted => new NotificationDefinition(
                category: NotificationCategory::Billing,
                severity: NotificationSeverity::Critical,
                defaultEmail: true,
                needsAction: true,
                actionLabel: 'Top up credits',
            ),
            self::PaymentFailed => new NotificationDefinition(
                category: NotificationCategory::Billing,
                severity: NotificationSeverity::Critical,
                defaultEmail: true,
                needsAction: true,
                actionLabel: 'Update payment',
            ),
            self::PaymentRecovered, self::SubscriptionRenewed => new NotificationDefinition(
                category: NotificationCategory::Billing,
                severity: NotificationSeverity::Success,
                actionLabel: 'Open billing',
            ),
            self::TrialEnding, self::PlanEnding => new NotificationDefinition(
                category: NotificationCategory::Billing,
                severity: NotificationSeverity::Warning,
                defaultEmail: true,
                actionLabel: 'View plans',
            ),
            self::OverageCapReached => new NotificationDefinition(
                category: NotificationCategory::Billing,
                severity: NotificationSeverity::Critical,
                defaultEmail: true,
                needsAction: true,
                actionLabel: 'Open credits',
            ),
            self::RunFailed => new NotificationDefinition(
                category: NotificationCategory::Runs,
                severity: NotificationSeverity::Critical,
                grouping: new NotificationGrouping(by: 'target_id', windowMinutes: 60),
                actionLabel: 'View run',
            ),
            self::ChannelPaused => new NotificationDefinition(
                category: NotificationCategory::Connections,
                severity: NotificationSeverity::Warning,
                defaultEmail: true,
                actionLabel: 'Open channels',
            ),
            self::ChannelResumed => new NotificationDefinition(
                category: NotificationCategory::Connections,
                severity: NotificationSeverity::Success,
                defaultEmail: true,
                actionLabel: 'Open channels',
            ),
            self::AccountNeedsReconnect => new NotificationDefinition(
                category: NotificationCategory::Connections,
                severity: NotificationSeverity::Warning,
                defaultEmail: true,
                needsAction: true,
                grouping: new NotificationGrouping(by: 'connector_credential_id', windowMinutes: 24 * 60),
                actionLabel: 'Reconnect',
            ),
            self::RunApprovalRequested => new NotificationDefinition(
                category: NotificationCategory::Runs,
                severity: NotificationSeverity::Warning,
                needsAction: true,
                actionLabel: 'Review approval',
            ),
            self::AgentActionApprovalRequested => new NotificationDefinition(
                category: NotificationCategory::Agents,
                severity: NotificationSeverity::Warning,
                defaultEmail: true,
                needsAction: true,
                actionLabel: 'Review actions',
            ),
            self::PublishReviewRequested => new NotificationDefinition(
                category: NotificationCategory::Runs,
                severity: NotificationSeverity::Warning,
                defaultEmail: true,
                needsAction: true,
                actionLabel: 'Review changes',
            ),
            self::PublishRequestDecided => new NotificationDefinition(
                category: NotificationCategory::Runs,
                severity: NotificationSeverity::Info,
                actionLabel: 'Open workflow',
            ),
            self::AgentEvalRegressed => new NotificationDefinition(
                category: NotificationCategory::Runs,
                severity: NotificationSeverity::Warning,
                actionLabel: 'See results',
            ),
            self::AgentReflectionsReady => new NotificationDefinition(
                category: NotificationCategory::Runs,
                severity: NotificationSeverity::Info,
                needsAction: true,
                actionLabel: 'Review suggestions',
            ),
            self::AgentReviewSkipped => new NotificationDefinition(
                category: NotificationCategory::Runs,
                severity: NotificationSeverity::Info,
                actionLabel: 'See reviews',
            ),
            self::AgentChatNeedsAttention => new NotificationDefinition(
                category: NotificationCategory::Agents,
                severity: NotificationSeverity::Warning,
                defaultEmail: true,
                needsAction: true,
                actionLabel: 'Open the chat',
            ),
            self::AgentReportReady => new NotificationDefinition(
                category: NotificationCategory::Agents,
                severity: NotificationSeverity::Info,
                defaultEmail: true,
                actionLabel: 'Open the report',
            ),
            self::TriggerDisabled => new NotificationDefinition(
                category: NotificationCategory::Triggers,
                severity: NotificationSeverity::Critical,
                defaultEmail: true,
                needsAction: true,
                actionLabel: 'Open triggers',
            ),
            self::ChannelDisabled => new NotificationDefinition(
                category: NotificationCategory::Connections,
                severity: NotificationSeverity::Critical,
                defaultEmail: true,
                needsAction: true,
                actionLabel: 'Open notification channels',
            ),
            self::AiProviderCredentialInvalid => new NotificationDefinition(
                category: NotificationCategory::Connections,
                severity: NotificationSeverity::Warning,
                defaultEmail: true,
                needsAction: true,
                grouping: new NotificationGrouping(by: 'ai_provider_credential_id', windowMinutes: 24 * 60),
                actionLabel: 'Open AI providers',
            ),
            self::AiProviderAvailabilityChanged => new NotificationDefinition(
                category: NotificationCategory::Connections,
                severity: NotificationSeverity::Warning,
                defaultEmail: true,
                grouping: new NotificationGrouping(by: 'provider', windowMinutes: 60),
                actionLabel: 'Open AI providers',
            ),
            self::ChannelAvailable => new NotificationDefinition(
                category: NotificationCategory::Connections,
                severity: NotificationSeverity::Success,
                defaultEmail: true,
                actionLabel: 'Open channels',
            ),
            self::SecurityAlert => new NotificationDefinition(
                category: NotificationCategory::Security,
                severity: NotificationSeverity::Warning,
                scope: NotificationScope::Account,
                defaultEmail: true,
                mandatory: true,
                actionLabel: 'Review your sessions',
            ),
            self::DataExportReady => new NotificationDefinition(
                category: NotificationCategory::Security,
                severity: NotificationSeverity::Success,
                scope: NotificationScope::Account,
                defaultEmail: true,
                mandatory: true,
                actionLabel: 'Download your data',
            ),
            self::ReferralJoined => new NotificationDefinition(
                category: NotificationCategory::Referrals,
                severity: NotificationSeverity::Info,
                scope: NotificationScope::Account,
            ),
            self::ReferralMilestoneReached => new NotificationDefinition(
                category: NotificationCategory::Referrals,
                severity: NotificationSeverity::Success,
                scope: NotificationScope::Account,
                defaultEmail: true,
            ),
            self::ReferralRewardGranted => new NotificationDefinition(
                category: NotificationCategory::Referrals,
                severity: NotificationSeverity::Info,
                scope: NotificationScope::Account,
                defaultEmail: true,
            ),
            self::OrbBriefReady, self::OrbMeetingBriefReady => new NotificationDefinition(
                category: NotificationCategory::Assistant,
                severity: NotificationSeverity::Info,
                actionLabel: 'Open Orb',
            ),
            self::OrbFollowUpDue => new NotificationDefinition(
                category: NotificationCategory::Assistant,
                severity: NotificationSeverity::Info,
                needsAction: true,
                actionLabel: 'Open Orb',
            ),
            self::PlatformMessage => new NotificationDefinition(
                category: NotificationCategory::ProductUpdates,
                severity: NotificationSeverity::Info,
                scope: NotificationScope::Account,
                mandatory: true,
                configurable: false,
            ),
            self::ProductNews => new NotificationDefinition(
                category: NotificationCategory::ProductUpdates,
                severity: NotificationSeverity::Info,
                scope: NotificationScope::Account,
                defaultEmail: true,
            ),
        };
    }

    /**
     * Get the frontend path following the notification leads to.
     *
     * @param  array<array-key, mixed>  $data
     */
    public function actionPath(?string $workspaceId, array $data): ?string
    {
        if ($this === self::SecurityAlert) {
            return '/settings/security';
        }

        if ($this === self::DataExportReady) {
            return '/settings/privacy';
        }

        if (in_array($this, [self::ReferralJoined, self::ReferralRewardGranted, self::ReferralMilestoneReached], true)) {
            return '/settings/referrals';
        }

        if ($this === self::PlatformMessage || $this === self::ProductNews) {
            return is_string($data['action_url'] ?? null) ? $data['action_url'] : null;
        }

        if ($workspaceId === null) {
            return null;
        }

        $workspace = '/'.rawurlencode($workspaceId);

        return match ($this) {
            self::MemberInvited, self::MemberJoined, self::MemberRemoved, self::MemberRoleChanged => "{$workspace}/settings/members",
            self::OwnershipTransferred => ($data['plan_renews'] ?? false) === true ? "{$workspace}/settings/billing" : "{$workspace}/settings/members",
            self::PlanPurchased, self::PaymentFailed, self::PaymentRecovered, self::SubscriptionRenewed => "{$workspace}/settings/billing",
            self::SubscriptionCanceled, self::TrialEnding, self::PlanEnding => "{$workspace}/settings/billing/plans",
            self::CreditPackPurchased, self::CreditsLow, self::CreditsExhausted, self::OverageCapReached => "{$workspace}/settings/billing/credits",
            self::ChannelDisabled => "{$workspace}/settings/notification-channels",
            self::ChannelPaused, self::ChannelResumed => "{$workspace}/settings/channels",
            self::AccountNeedsReconnect => "{$workspace}/apps".self::query('account', $data['connector_credential_id'] ?? null),
            self::RunFailed => "{$workspace}/runs/".rawurlencode(is_string($data['run_id'] ?? null) ? $data['run_id'] : ''),
            self::RunApprovalRequested => is_string($data['run_id'] ?? null) ? "{$workspace}/runs/".rawurlencode($data['run_id']) : "{$workspace}/approvals",
            self::AgentActionApprovalRequested => "{$workspace}/approvals",
            self::TriggerDisabled => "{$workspace}/settings/triggers",
            self::PublishReviewRequested, self::PublishRequestDecided => is_string($data['workflow_id'] ?? null)
                ? "{$workspace}/workflows/".rawurlencode($data['workflow_id']).self::query('publish_request', $data['publish_request_id'] ?? null)
                : "{$workspace}/workflows",
            self::AiProviderCredentialInvalid, self::AiProviderAvailabilityChanged => "{$workspace}/settings/ai-providers",
            self::ChannelAvailable => "{$workspace}/settings/channels",
            self::AgentEvalRegressed => is_string($data['agent_id'] ?? null) ? "{$workspace}/agents/".rawurlencode($data['agent_id']).'/evals' : "{$workspace}/agents",
            self::AgentChatNeedsAttention, self::AgentReportReady => "{$workspace}/agents/".rawurlencode(is_string($data['agent_id'] ?? null) ? $data['agent_id'] : '').'/conversations/'.rawurlencode(is_string($data['conversation_id'] ?? null) ? $data['conversation_id'] : ''),
            self::AgentReflectionsReady, self::AgentReviewSkipped => is_string($data['agent_id'] ?? null) ? "{$workspace}/agents/".rawurlencode($data['agent_id']).'/reflections' : "{$workspace}/agents",
            self::OrbBriefReady, self::OrbMeetingBriefReady, self::OrbFollowUpDue => "{$workspace}/assistant",
        };
    }

    /**
     * Get the label of the notification's button.
     *
     * @param  array<array-key, mixed>  $data
     */
    public function actionLabel(array $data): ?string
    {
        if ($this === self::PlatformMessage || $this === self::ProductNews) {
            return is_string($data['action_label'] ?? null) ? $data['action_label'] : null;
        }

        if ($this === self::OwnershipTransferred && ($data['plan_renews'] ?? false) === true) {
            return 'Open billing';
        }

        return $this->definition()->actionLabel;
    }

    /**
     * Get the events the bell's "Needs action" filter shows.
     *
     * @return list<string>
     */
    public static function needingAction(): array
    {
        return array_values(array_map(
            fn (self $event): string => $event->value,
            array_filter(self::cases(), fn (self $event): bool => $event->definition()->needsAction),
        ));
    }

    /**
     * Get the catalogue the settings page and bell are built from, grouped by category.
     *
     * @return list<array<string, mixed>>
     */
    public static function categorizedCatalog(): array
    {
        $catalog = [];

        foreach (NotificationCategory::cases() as $category) {
            $events = array_values(array_filter(self::cases(), fn (self $event): bool => $event->definition()->category === $category));

            if ($events === []) {
                continue;
            }

            $catalog[] = [
                'key' => $category->value,
                'preference_key' => $category->preferenceKey(),
                'label' => $category->label(),
                'description' => $category->description(),
                'icon' => $category->icon(),
                'events' => array_map(fn (self $event): array => [
                    'key' => $event->value,
                    'label' => $event->label(),
                    'severity' => $event->definition()->severity->value,
                    'scope' => $event->definition()->scope->value,
                    'mandatory' => $event->definition()->mandatory,
                    'configurable' => $event->definition()->configurable,
                    'needs_action' => $event->definition()->needsAction,
                    'defaults' => ['in_app' => $event->definition()->defaultInApp, 'email' => $event->definition()->defaultEmail],
                ], $events),
            ];
        }

        return $catalog;
    }

    /** Get the query string that opens one thing on the page a path leads to, or nothing without an id. */
    private static function query(string $name, mixed $id): string
    {
        return is_string($id) && $id !== '' ? '?'.http_build_query([$name => $id]) : '';
    }
}
