<?php

declare(strict_types=1);

namespace App\Services\Workflows\Builder;

use App\Data\Integrations\NodeDescriptor;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workflows\WorkflowBuilderMessage;
use App\Services\Integrations\Registry\NodeRegistry;

/** Describe the steps and accounts a member picked in their message, so the agent gets ids rather than names. */
final readonly class MessageReferences
{
    public function __construct(private NodeRegistry $nodes) {}

    /** Get the references block, or an empty string when the message picked none. */
    public function describe(WorkflowBuilderMessage $message): string
    {
        $context = $message->context ?? [];

        $steps = array_map(fn (NodeDescriptor $node): string => "- {$node->type} ({$node->name})", array_values(array_filter(array_map($this->nodes->descriptor(...), $context['nodes'] ?? []))));

        $credentials = $context['credentials'] ?? [];

        $accounts = $message->user === null || $credentials === [] ? [] : ConnectorCredential::query()
            ->with('connector')
            ->where('workspace_id', $message->session->workspace_id)
            ->whereIn('id', $credentials)
            ->visibleTo($message->user)
            ->get()
            ->map(fn (ConnectorCredential $credential): string => sprintf('- "%s", a %s account: credential_id %s', $credential->name, $credential->connector->key, $credential->id))
            ->all();

        if ($steps === [] && $accounts === []) {
            return '';
        }

        return implode("\n", array_filter([
            '<referenced>',
            $steps !== [] ? "Steps the user asked for:\n".implode("\n", $steps) : null,
            $accounts !== [] ? "Accounts the user chose (set each matching node's config credential_id to it):\n".implode("\n", $accounts) : null,
            '</referenced>',
        ]));
    }
}
