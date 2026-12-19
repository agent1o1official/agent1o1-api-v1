<?php

declare(strict_types=1);

namespace App\Enums\Auth;

/** What a public API key is allowed to do. */
enum ApiKeyAbility: string
{
    /** Everything below. */
    case All = '*';

    /** Read workflows, their graphs, and their input interfaces. */
    case WorkflowsRead = 'workflows:read';

    /** Author workflows (create, edit, publish) and run them (start, cancel, retry). */
    case WorkflowsWrite = 'workflows:write';

    /** Start agent sessions, send messages, and list the agents available to do so with. */
    case AgentsInvoke = 'agents:invoke';

    /** Read run history, including per-node results. */
    case RunsRead = 'runs:read';

    /** Read the connector catalog and provision the workspace's credentials. */
    case ConnectorsManage = 'connectors:manage';
}
