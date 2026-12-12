<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Ai\AiProviderCredential;

/** Bring back a removed AI provider key; it is the default again only if no other key of its kind is. */
final readonly class RestoreAiProviderKey
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /** Restore it. */
    public function handle(AiProviderCredential $credential): AiProviderCredential
    {
        $credential->restore();

        if (! $credential->groupHasDefault()) {
            $credential->markAsDefault();
        } elseif ($credential->is_default) {
            $credential->forceFill(['is_default' => false])->save();
        }

        $this->recordAuditEvent->handle($credential->workspace, AuditAction::AiProviderCredentialRestored, $credential, ['execution_provider' => $credential->execution_provider]);

        return $credential;
    }
}
