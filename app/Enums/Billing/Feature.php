<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/**
 * Keys looked up against `Plan.features` (a plain `[key => bool]` JSON map)
 * via `Plan::hasFeature()`.
 */
/** Something a plan turns on, looked up in the plan's features by its value. */
enum Feature: string
{
    case CreditPacks = 'credit_packs';
    case CreditOverage = 'credit_overage';
    case GitSync = 'git_sync';
    case WorkflowApprovals = 'workflow_approvals';
    case CustomNodes = 'custom_nodes';
    case PrioritySupport = 'priority_support';

    /**
     * Workflow pages anyone with the link can use, not just workspace members.
     */
    case PublicPages = 'public_pages';

    /**
     * Hiding the "Made with Agent1o1" badge on workflow pages. Without it
     * the badge always shows, whatever the page's theme says.
     */
    case RemoveBranding = 'remove_branding';

    /**
     * The personal assistant's Smart Inbox (labels new mail, drafts replies).
     */
    case SmartInbox = 'smart_inbox';

    /**
     * The assistant's cloud computer for running code.
     */
    case AssistantSandbox = 'assistant_sandbox';

    /**
     * Texting the assistant by SMS.
     */
    case AssistantSms = 'assistant_sms';
}
