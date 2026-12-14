<?php

declare(strict_types=1);

namespace App\Services\Integrations\Options;

use App\Contracts\Integrations\OptionsSource;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Credentials\CredentialResolver;
use App\Services\Integrations\Credentials\CredentialTokens;
use App\Services\Integrations\Registry\NodeDiscovery;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Load the choices of a node setting, such as Slack channels, with the account the node would run with.
 *
 * A list that depends on other settings needs them filled in first, and typed
 * in: a value from an earlier step isn't known until the workflow runs.
 */
final readonly class NodeOptions
{
    /** Sources of the platform itself, which need no connected account. */
    private const array INTERNAL_PREFIXES = ['workspace', 'ai', 'system'];

    public function __construct(
        private NodeRegistry $registry,
        private NodeDiscovery $discovery,
        private CredentialResolver $credentials,
        private CredentialTokens $tokens,
    ) {}

    /**
     * Load one page of choices for a node's field.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws ValidationException when the node, field or settings it depends on are wrong
     * @throws ConnectorFailed when no account can load the list
     */
    public function load(Workspace $workspace, User $user, string $type, string $field, array $config, ?string $search = null, ?string $cursor = null): NodeOptionsPage
    {
        $node = $this->registry->descriptor($type)
            ?? throw ValidationException::withMessages(['type' => "No node is registered for type [{$type}]."]);

        $properties = is_array($node->configSchema['properties'] ?? null) ? $node->configSchema['properties'] : [];
        $options = data_get($properties, [$field, 'x-options']);
        $source = data_get($options, 'source');

        if (! is_string($source)) {
            throw ValidationException::withMessages(['field' => "The [{$field}] field of [{$type}] has no options to load."]);
        }

        $dependsOn = data_get($options, 'depends_on');
        $this->assertDependenciesUsable($properties, is_array($dependsOn) ? $dependsOn : [], $config);

        $credentialId = $config['credential_id'] ?? null;
        $credentialId = is_string($credentialId) && ! str_contains($credentialId, '{{') ? $credentialId : null;
        $credential = null;

        if (! in_array(Str::before($source, '.'), self::INTERNAL_PREFIXES, true)) {
            try {
                $credential = $this->credentials->resolve($node->category, $workspace->id, $user->id, $credentialId);
            } catch (ConnectorFailed) {
                $app = Connector::query()->where('key', $node->category)->value('name');

                throw new ConnectorFailed('Connect a '.(is_string($app) ? $app : Str::headline($node->category)).' account (or choose one in Account) to load this list.');
            }
        }

        $query = new NodeOptionsQuery(
            workspace: $workspace,
            user: $user,
            config: $config,
            token: $credential instanceof ConnectorCredential ? $this->tokens->accessToken($credential) : null,
            search: $search,
            cursor: $cursor,
            credentialData: $credential->data ?? [],
        );

        return $this->source($source)->load($source, $query);
    }

    /**
     * Fail unless every setting the list depends on is typed in.
     *
     * @param  array<array-key, mixed>  $properties
     * @param  array<array-key, mixed>  $dependsOn
     * @param  array<string, mixed>  $config
     *
     * @throws ValidationException
     */
    private function assertDependenciesUsable(array $properties, array $dependsOn, array $config): void
    {
        foreach ($dependsOn as $dependency) {
            $dependency = is_string($dependency) ? $dependency : '';
            $value = $config[$dependency] ?? null;
            $title = data_get($properties, [$dependency, 'title']);
            $title = is_string($title) ? $title : Str::headline($dependency);

            if (! is_scalar($value) || trim((string) $value) === '') {
                throw ValidationException::withMessages(["config.{$dependency}" => "Choose a {$title} first."]);
            }

            if (str_contains((string) $value, '{{')) {
                throw ValidationException::withMessages(["config.{$dependency}" => "{$title} is set from an earlier step, so this list can't be loaded. Type a value instead."]);
            }
        }
    }

    /**
     * Build the class that loads a source.
     *
     * @throws LogicException when nothing loads it
     */
    private function source(string $source): OptionsSource
    {
        $class = $this->registry->optionSources()[$source] ?? $this->discovery->optionSources()[$source] ?? throw new LogicException("No options source is registered for [{$source}].");
        $instance = resolve($class);

        return $instance instanceof OptionsSource ? $instance : throw new LogicException("[{$class}] is not an options source.");
    }
}
