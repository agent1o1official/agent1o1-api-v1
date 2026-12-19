<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Credentials\CredentialUsage;
use Illuminate\Support\Facades\DB;

/** Remove a connected account, optionally moving what uses it onto another first. */
final readonly class DisconnectAccount
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
        private CredentialUsage $usage,
    ) {}

    /**
     * Delete it; steps using it then fall back to the default account, or to the replacement when one is given.
     *
     * @throws ConnectorFailed
     */
    public function handle(ConnectorCredential $credential, ?ConnectorCredential $replacement = null): void
    {
        if ($replacement instanceof ConnectorCredential) {
            $this->ensureCanReplace($credential, $replacement);
        }

        DB::transaction(function () use ($credential, $replacement): void {
            if ($replacement instanceof ConnectorCredential) {
                $this->moveTo($credential, $replacement);
            }

            $credential->delete();
        });

        $this->recordAuditEvent->handle($credential->workspace, AuditAction::ConnectorCredentialDeleted, $credential, ['name' => $credential->name]);
    }

    /** Move what pins the account onto the replacement, which also takes over as default when the old one was. */
    private function moveTo(ConnectorCredential $credential, ConnectorCredential $replacement): void
    {
        $moved = $this->usage->move($credential, $replacement);

        if ((bool) $credential->getAttribute('is_default')) {
            $replacement->markAsDefault();
        }

        $this->recordAuditEvent->handle($credential->workspace, AuditAction::ConnectorCredentialReassigned, $replacement, ['from' => $credential->id, ...$moved]);
    }

    /**
     * Make sure the replacement can stand in: another account for the same app, shared when the old one was, and still working.
     *
     * @throws ConnectorFailed
     */
    private function ensureCanReplace(ConnectorCredential $credential, ConnectorCredential $replacement): void
    {
        $message = match (true) {
            $credential->is($replacement) => 'Pick a different account to move to.',
            $credential->workspace_id !== $replacement->workspace_id, $credential->connector_id !== $replacement->connector_id => 'The replacement must be another account for the same app.',
            $credential->scope === ConnectorCredentialScope::Team && $replacement->scope !== ConnectorCredentialScope::Team => 'A shared account can only be replaced by another shared account.',
            $replacement->isExpired() && ! $replacement->canRefresh(), isset($replacement->data['refresh_rejected_at']) => 'The replacement account has expired. Reconnect it first.',
            default => null,
        };

        if ($message !== null) {
            throw new ConnectorFailed($message);
        }
    }
}
