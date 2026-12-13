<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\FlowLogic;

use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/** Pauses the run until a member approves or rejects it, optionally collecting answers with the decision. */
#[AsNode(type: 'human_approval', category: 'flow-logic', icon: 'user-check-01')]
final class HumanApprovalNode extends EngineNode implements DeclaresOutputSchema
{
    /** Get the node's name. */
    public function name(): string
    {
        return 'Human Approval';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Pauses the run until a workspace member approves or rejects it. Add questions to collect a reason, a budget or a choice along with the decision.';
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'title' => Field::text('What needs approving', 'Shown to the person deciding. Use {{templates}} to include details from earlier steps.', 'Refund of {{ nodes.order.total }} for {{ nodes.order.customer }}'),
            'instructions' => Field::textarea('Instructions', 'What to check before deciding, and what each answer will do.'),
            'fields' => array_diff_key(Field::json('Questions', 'Optional. A list of questions the person answers when approving, e.g. [{"key": "budget", "label": "Approved budget", "type": "number", "required": true}]. Types: text, textarea, number, boolean, select (give "options"), email, date. Answers are available as {{ nodes.approval.inputs.budget }}.', 'array'), ['type' => true]),
        ]];
    }

    /**
     * Describe what later steps can read.
     *
     * @return array<string, mixed>
     */
    public function outputSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'approved' => ['title' => 'Approved', 'description' => 'True when the person approved.'],
            'inputs' => ['title' => 'Answers', 'description' => 'What they answered, by question name. Only when the step has questions.'],
            'message' => ['title' => 'Note', 'description' => 'The note they left with their decision, if any.'],
        ]];
    }
}
