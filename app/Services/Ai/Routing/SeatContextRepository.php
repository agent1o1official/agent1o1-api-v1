<?php

declare(strict_types=1);

namespace App\Services\Ai\Routing;

use App\Data\Ai\CredentialRef;
use App\Data\Ai\SeatContext;
use App\Data\Ai\SourcePreference;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Ai\WorkspaceModelPreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Build, and cache per workspace, what a member's AI calls may run on.
 *
 * The cache is cleared whenever the workspace's keys, key policy or model preferences change.
 */
final class SeatContextRepository
{
    private const int TTL_SECONDS = 600;

    /** Forget a workspace's cached contexts. */
    public static function bump(string $workspaceId): void
    {
        // The database cache store won't increment a key that doesn't exist yet.
        Cache::add(self::versionKey($workspaceId), 0);
        Cache::increment(self::versionKey($workspaceId));
    }

    /** Get the context for a member, or for the workspace itself when there is no member. */
    public function for(string $workspaceId, ?string $userId): SeatContext
    {
        $version = Cache::get(self::versionKey($workspaceId), 0);
        $key = "ai-access:seat:{$workspaceId}:".($userId ?? '-').':'.(is_scalar($version) ? (string) $version : '0');

        return Cache::remember($key, self::TTL_SECONDS, fn (): SeatContext => $this->build($workspaceId, $userId));
    }

    /** Get the cache key that versions a workspace's contexts. */
    private static function versionKey(string $workspaceId): string
    {
        return "ai-access:seat:{$workspaceId}:version";
    }

    /** Read the policy, working keys and preferences. */
    private function build(string $workspaceId, ?string $userId): SeatContext
    {
        $policy = WorkspaceAiKeyPolicy::forWorkspace($workspaceId);

        $credentials = AiProviderCredential::query()
            ->where('workspace_id', $workspaceId)
            ->where('validation_status', AiProviderCredentialStatus::Valid)
            ->where(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Team)
                ->when($userId !== null, fn (Builder $query): Builder => $query->orWhere(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Personal)->where('created_by', $userId))))
            ->get()
            ->sortBy(fn (AiProviderCredential $credential): array => [
                $credential->scope === ConnectorCredentialScope::Personal ? 0 : 1,
                $credential->is_default ? 0 : 1,
                $credential->created_at?->getTimestamp() ?? 0,
            ])
            ->map(fn (AiProviderCredential $credential): CredentialRef => new CredentialRef(
                $credential->id,
                $credential->execution_provider,
                $credential->scope === ConnectorCredentialScope::Personal,
                $credential->created_by,
                $credential->isOAuth() ? $credential->token_expires_at?->getTimestamp() : null,
            ))
            ->values()
            ->all();

        $preferences = [];

        foreach (WorkspaceModelPreference::query()->where('workspace_id', $workspaceId)->get() as $preference) {
            $preferences[$preference->model_catalog_id] = match (true) {
                $preference->model_route_id !== null => SourcePreference::platform($preference->model_route_id, $preference->strict),
                $preference->own_key_provider !== null => SourcePreference::ownKey($preference->own_key_provider, $preference->strict),
                default => SourcePreference::automatic(),
            };
        }

        return new SeatContext($workspaceId, $userId, $policy->platform_usage, $policy->allow_personal_keys, $policy->team_keys_cover_personal_assistants, array_values($credentials), $preferences);
    }
}
