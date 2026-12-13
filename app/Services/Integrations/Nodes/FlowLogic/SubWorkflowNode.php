<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\FlowLogic;

use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/** Runs another published workflow as a child run and waits for it; its output is the child's. */
#[AsNode(type: 'subflow', category: 'flow-logic', icon: 'workflow-square-02')]
final class SubWorkflowNode extends EngineNode
{
    /** Get the node's name. */
    public function name(): string
    {
        return 'Sub-Workflow';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Runs another workflow as a child run and waits for it to complete.';
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return ['type' => 'object', 'required' => ['workflow_id'], 'properties' => [
            'workflow_id' => Field::dynamic('Workflow', 'workspace.workflows', allowCustom: false),
            'input' => ['type' => ['object', 'null'], 'title' => 'Input', 'description' => 'Passed to the workflow as its run input (JSON).', 'x-widget' => 'json'],
        ]];
    }
}
