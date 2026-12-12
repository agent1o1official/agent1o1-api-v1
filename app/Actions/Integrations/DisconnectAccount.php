<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Integrations\ConnectorCredential;

/** Remove a connected account. */
final readonly class DisconnectAccount
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /** Delete it; steps using it then fall back to the default account. */
    public function handle(ConnectorCredential $credential): void
    {
        $credential->delete();

        $this->recordAuditEvent->handle($credential->workspace, AuditAction::ConnectorCredentialDeleted, $credential, ['name' => $credential->name]);
    }
}
