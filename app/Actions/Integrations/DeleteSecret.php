<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Integrations\Secret;
use App\Models\Workspaces\Workspace;

/** Delete a workspace secret; it is revoked at once, and its key can be used again. */
final readonly class DeleteSecret
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /** Delete it for good. */
    public function handle(Workspace $workspace, Secret $secret): void
    {
        $secret->delete();

        $this->recordAuditEvent->handle($workspace, AuditAction::SecretDeleted, $secret, ['key' => $secret->key]);
    }
}
