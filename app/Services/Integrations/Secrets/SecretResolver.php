<?php

declare(strict_types=1);

namespace App\Services\Integrations\Secrets;

use App\Models\Integrations\Secret;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Templates\TemplatePaths;

/**
 * Find the workspace secrets a step's settings reference, as {{ secrets.KEY }} or {{ vars.KEY }}.
 *
 * Values go into the template data only, never to the node itself, so a node
 * can't walk them looking for values it wasn't given.
 */
final readonly class SecretResolver
{
    private const array PREFIXES = ['secrets', 'vars'];

    /**
     * Resolve the secrets the settings reference, marking them used unless they are only being checked.
     *
     * @param  array<string, mixed>  $config
     */
    public function forConfig(string $workspaceId, array $config, bool $markUsed = true): ResolvedSecrets
    {
        $keys = $this->referencedKeys($config);

        if ($keys === []) {
            return new ResolvedSecrets;
        }

        $secrets = Secret::query()->where('workspace_id', $workspaceId)->whereIn('key', $keys)->get();
        $missing = array_values(array_diff($keys, Cast::strings($secrets->pluck('key')->all())));

        if ($secrets->isEmpty()) {
            return new ResolvedSecrets(missing: $missing);
        }

        if ($markUsed) {
            // The base query leaves updated_at alone, so it keeps saying when a member last changed the secret.
            Secret::query()->whereKey($secrets->modelKeys())->toBase()->update(['last_used_at' => now()]);
        }

        $values = [];
        $sensitive = [];

        foreach ($secrets as $secret) {
            $values[$secret->key] = $secret->value;

            if ($secret->is_secret) {
                $sensitive[] = $secret->key;
            }
        }

        return new ResolvedSecrets($values, $sensitive, $missing);
    }

    /**
     * Get the missing keys each top-level field references, to point a publish error at the field.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, list<string>>
     */
    public function missingByField(string $workspaceId, array $config): array
    {
        $byField = [];

        foreach ($config as $field => $value) {
            $keys = $this->referencedKeys(['value' => $value]);

            if ($keys !== []) {
                $byField[$field] = $keys;
            }
        }

        if ($byField === []) {
            return [];
        }

        $existing = Secret::query()->where('workspace_id', $workspaceId)->whereIn('key', array_merge(...array_values($byField)))->pluck('key')->all();
        $existing = Cast::strings($existing);

        return array_filter(array_map(fn (array $keys): array => array_values(array_diff($keys, $existing)), $byField));
    }

    /**
     * Determine whether the settings reference a value stored as secret, without marking it used.
     *
     * @param  array<string, mixed>  $config
     */
    public function usesSecret(string $workspaceId, array $config): bool
    {
        $keys = $this->referencedKeys($config);

        return $keys !== [] && Secret::query()->where('workspace_id', $workspaceId)->whereIn('key', $keys)->where('is_secret', true)->exists();
    }

    /**
     * Get the secret keys a settings tree references; a deeper path still names its first key.
     *
     * @param  array<string, mixed>  $config
     *
     * @return list<string>
     */
    private function referencedKeys(array $config): array
    {
        $keys = [];

        foreach (TemplatePaths::referencedIn($config) as $path) {
            $segments = explode('.', $path);

            if (count($segments) >= 2 && in_array($segments[0], self::PREFIXES, true)) {
                $keys[] = $segments[1];
            }
        }

        return array_values(array_unique($keys));
    }
}
