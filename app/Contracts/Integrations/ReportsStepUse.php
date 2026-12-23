<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

use App\Data\Integrations\StepUse;
use App\Models\Integrations\Secret;
use App\Models\Workspaces\Workspace;

/** Something that can name the workflows whose steps use an app or a secret, so people see what depends on it. */
interface ReportsStepUse
{
    /**
     * List the workflows with steps of the given node types, how many of those steps pick no account, and whether the published version has any.
     *
     * @param  list<string>  $nodeTypes
     *
     * @return list<StepUse>
     */
    public function ofNodes(Workspace $workspace, array $nodeTypes): array;

    /**
     * List the workflows with steps whose settings reference the secret, and whether the published version has any.
     *
     * @return list<StepUse>
     */
    public function ofSecret(Secret $secret): array;
}
