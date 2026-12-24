<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Data\Auth\NewApiKey;
use App\Enums\Auth\ApiKeyAbility;
use App\Enums\Workspaces\AuditAction;
use App\Models\Auth\ApiKey;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;

/** Create a public API key for a workspace. */
final readonly class CreateApiKey
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Create the key; its plain text is returned now and never stored.
     *
     * @param  list<ApiKeyAbility>  $abilities
     */
    public function handle(Workspace $workspace, string $name, array $abilities, ?CarbonImmutable $expiresAt = null): NewApiKey
    {
        $plainTextKey = ApiKey::generate();

        $apiKey = ApiKey::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => $name,
            'hashed_key' => ApiKey::hash($plainTextKey),
            'abilities' => array_map(fn (ApiKeyAbility $ability): string => $ability->value, $abilities),
            // The column holds no offset, so a time given with one is moved to the app's timezone first.
            'expires_at' => $expiresAt?->setTimezone(config()->string('app.timezone')),
        ]);

        $this->recordAuditEvent->handle($workspace, AuditAction::ApiKeyCreated, $apiKey, ['name' => $name]);

        return new NewApiKey($apiKey, $plainTextKey);
    }
}
