<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Models\Integrations\CustomNode;

/** Delete a workspace's custom node. */
final readonly class DeleteCustomNode
{
    /** Delete it. */
    public function handle(CustomNode $node): void
    {
        $node->delete();
    }
}
