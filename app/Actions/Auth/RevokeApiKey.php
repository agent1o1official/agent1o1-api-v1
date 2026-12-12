<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Auth\ApiKey;

/** Revoke a public API key. */
final readonly class RevokeApiKey
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /** Delete the key, so it stops working at once. */
    public function handle(ApiKey $apiKey): void
    {
        $apiKey->delete();

        $this->recordAuditEvent->handle($apiKey->workspace, AuditAction::ApiKeyRevoked, $apiKey, ['name' => $apiKey->name]);
    }
}
