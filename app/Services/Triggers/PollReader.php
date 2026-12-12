<?php

declare(strict_types=1);

namespace App\Services\Triggers;

use App\Contracts\Integrations\KeepsTriggerState;
use App\Contracts\Integrations\SchedulesTriggerPolls;
use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Data\Triggers\PolledItems;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Triggers\Trigger;
use App\Services\Http\SafeHttp;
use App\Services\Integrations\Credentials\CredentialTokens;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use RuntimeException;

/**
 * Read what a polling trigger sees right now, without recording or starting anything.
 *
 * Items come from a plain endpoint described by the trigger's settings, sent
 * with its account's token, or from an app reader node switched on as a
 * trigger, which does its own reading as the trigger's owner.
 */
final readonly class PollReader
{
    public function __construct(
        private SafeHttp $http,
        private CredentialTokens $tokens,
        private NodeRegistry $nodes,
    ) {}

    /** Read the trigger's items; a sample shows example items and never moves a reader's state. */
    public function read(Trigger $trigger, bool $forSample = false): PolledItems
    {
        $config = [...($trigger->preset()->config ?? []), ...($trigger->config ?? [])];

        return is_string($config['node_type'] ?? null) ? $this->readerItems($trigger, $config, $forSample) : $this->urlItems($trigger, $config);
    }

    /**
     * Read items from a plain endpoint, oldest first, asking for those after the last one seen when it pages by cursor.
     *
     * @param  array<string, mixed>  $config
     */
    private function urlItems(Trigger $trigger, array $config): PolledItems
    {
        $url = Cast::string($config['url'] ?? '');

        if ($url === '') {
            throw new RuntimeException("Polling trigger {$trigger->id} has no URL.");
        }

        $cursorParam = Cast::string($config['cursor_param'] ?? '');
        $cursorValue = $trigger->poll_cursor['value'] ?? null;
        $query = $cursorParam !== '' && is_scalar($cursorValue) ? [$cursorParam => $cursorValue] : [];

        $response = $this->http->send(strtolower(Cast::string($config['method'] ?? 'get')) ?: 'get', $url, $this->authHeaders($trigger), query: $query)->throw();
        $itemsPath = Cast::string($config['items_path'] ?? '');
        $items = Cast::rows($itemsPath === '' ? $response->json() : data_get($response->json(), $itemsPath));

        if (($config['newest_first'] ?? false) === true) {
            $items = array_reverse($items);
        }

        $idPath = Cast::string($config['id_path'] ?? '') ?: 'id';
        $cursorPath = Cast::string($config['cursor_path'] ?? '') ?: $idPath;

        return new PolledItems(
            $items,
            fn (array $item): string => Cast::string(data_get($item, $idPath)),
            fn (array $item): array => $item,
            fn (array $item): mixed => data_get($item, $cursorPath),
        );
    }

    /**
     * Read items through an app reader node switched on as a trigger.
     *
     * @param  array<string, mixed>  $config
     */
    private function readerItems(Trigger $trigger, array $config, bool $forSample): PolledItems
    {
        $type = Cast::string($config['node_type']);
        $node = $this->nodes->has($type) ? $this->nodes->resolve($type) : null;

        if (! $node instanceof SupportsTriggerMode) {
            throw new RuntimeException("Node type [{$type}] can't act as a trigger.");
        }

        $nodeConfig = Cast::array($config['node_config'] ?? []);

        if ($trigger->credential_id !== null) {
            $nodeConfig['credential_id'] = $trigger->credential_id;
        }

        $context = new NodeContext($trigger->workspace_id, $trigger->actingUser()?->id);
        $readConfig = $node->triggerReadConfig($nodeConfig);
        $idOf = fn (array $item): string => $node->triggerItemId(Cast::array($item));
        $expand = fn (array $item): array => $node->expandTriggerItem($context, $nodeConfig, Cast::array($item));

        if ($node instanceof KeepsTriggerState) {
            if ($forSample) {
                return new PolledItems($node->triggerSampleItems($context, $readConfig), $idOf, $expand, $idOf);
            }

            $fingerprint = hash('sha256', json_encode($nodeConfig, JSON_THROW_ON_ERROR));
            $previous = $trigger->poll_cursor['state'] ?? null;
            $previous = is_array($previous) && ($previous['_config'] ?? null) === $fingerprint ? Cast::array(array_diff_key($previous, ['_config' => true])) : null;
            ['items' => $items, 'state' => $state] = $node->pollSince($context, $readConfig, $previous);

            return new PolledItems($items, $idOf, $expand, $idOf, nextState: [...$state, '_config' => $fingerprint]);
        }

        $output = $node->execute($context, $readConfig);
        $items = $node->triggerItems($output, $nodeConfig);

        if ($node->triggerListsNewestFirst()) {
            $items = array_reverse($items);
        }

        return new PolledItems($items, $idOf, $expand, $idOf, $node instanceof SchedulesTriggerPolls ? $node->nextTriggerPollAt($output, $nodeConfig) : null);
    }

    /**
     * Get the bearer header for the trigger's account: a team one, or the owner's own.
     *
     * @return array<string, string>
     *
     * @throws ConnectorFailed
     */
    private function authHeaders(Trigger $trigger): array
    {
        if ($trigger->credential_id === null) {
            return [];
        }

        $credential = ConnectorCredential::query()->where('workspace_id', $trigger->workspace_id)->find($trigger->credential_id);
        $owner = $trigger->actingUser();

        if ($credential === null || ($owner instanceof User && ! $credential->isVisibleTo($trigger->workspace, $owner))) {
            throw new ConnectorFailed("Polling trigger {$trigger->id} has no usable account.");
        }

        return ['Authorization' => 'Bearer '.$this->tokens->accessToken($credential)];
    }
}
