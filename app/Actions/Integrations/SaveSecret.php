<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Auth\User;
use App\Models\Integrations\Secret;
use App\Models\Workspaces\Workspace;

/** Create or change a workspace secret or variable. */
final readonly class SaveSecret
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Save it; only the key is recorded in the audit trail, never the value.
     *
     * @param  array{key?: string, description?: ?string, value?: string, is_secret?: bool}  $attributes
     */
    public function handle(Workspace $workspace, User $user, array $attributes, ?Secret $secret = null): Secret
    {
        if (! $secret instanceof Secret) {
            $secret = Secret::query()->create([...$attributes, 'workspace_id' => $workspace->id, 'created_by' => $user->id]);
            $this->recordAuditEvent->handle($workspace, AuditAction::SecretCreated, $secret, ['key' => $secret->key]);

            return $secret;
        }

        $secret->update($attributes);
        $this->recordAuditEvent->handle($workspace, AuditAction::SecretUpdated, $secret, ['key' => $secret->key, 'fields' => array_keys($attributes)]);

        return $secret;
    }
}
