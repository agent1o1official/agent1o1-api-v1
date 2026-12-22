<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Workflows\ValidationIssue;
use App\Enums\Billing\PlanLimit;
use App\Enums\Triggers\TriggerType;
use App\Enums\Workflows\TriggerNodeType;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Auth\Timezones;
use App\Services\Billing\PlanLimits;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Keep a workflow's triggers in step with the graph being published.
 *
 * Each schedule, webhook and polling step gets one trigger, and so does each
 * app reader switched on as a trigger; triggers whose step is gone are
 * deleted. A republish keeps a webhook's URL and secret. On or off follows
 * the step's switch when the trigger is made, and afterwards only when the
 * author flipped it, so a trigger the breaker switched off isn't quietly
 * switched back on.
 *
 * @phpstan-import-type GraphNode from Workflow
 *
 * @phpstan-type Row array{type: TriggerType, config: array<string, mixed>, credential_id: ?string, active: bool, switch: string}
 */
final readonly class TriggerNodeSync
{
    private const array APP_TRIGGER_KEYS = ['activate', 'poll_interval_minutes', 'if_already_running', 'max_failures', 'max_concurrent_runs', 'max_runs_per_minute', 'batch_seconds', 'debounce_seconds', 'storm_limit', 'start_from'];

    private const array RUN_CONTROL_KEYS = ['if_already_running', 'max_failures', 'max_concurrent_runs', 'max_runs_per_minute', 'batch_seconds', 'debounce_seconds', 'storm_limit'];

    private const array POLLING_KEYS = ['url', 'method', 'items_path', 'id_path', 'newest_first', 'start_from', 'poll_interval_minutes', 'cursor_param', 'cursor_path', 'filters'];

    public function __construct(
        private PlanLimits $limits,
        private NodeRegistry $nodes,
    ) {}

    /**
     * Create, update and delete the workflow's step-owned triggers to match the graph being published.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<array<string, mixed>>  $previousNodes  the graph live before this publish
     *
     * @throws WorkflowInvalid when a polling step's account can't be used
     * @throws PlanLimitExceeded
     */
    public function sync(Workflow $workflow, array $nodes, ?User $actor = null, array $previousNodes = []): void
    {
        $previous = [];

        foreach ($previousNodes as $node) {
            $previous[Cast::string($node['key'] ?? '')] = Cast::array($node['config'] ?? []);
        }

        $existing = Trigger::query()->with('workspace')->where('target_type', 'workflow')->where('target_id', $workflow->id)->whereNotNull('trigger_node_key')->get()->keyBy('trigger_node_key');
        $plans = [];

        foreach ($nodes as $node) {
            $key = Cast::string($node['key'] ?? '');
            $trigger = $existing->get($key);
            $row = $this->rowFor($workflow, $key, Cast::string($node['type'] ?? ''), Cast::array($node['config'] ?? []), $trigger, $actor);

            if ($row !== null) {
                $wasOn = array_key_exists($key, $previous) ? $this->isOn($row['switch'], $previous[$key]) : null;
                $plans[] = ['key' => $key, 'row' => $row, 'wasOn' => $wasOn, 'trigger' => $trigger];
            }
        }

        DB::transaction(function () use ($workflow, $existing, $plans, $actor): void {
            Workspace::query()->whereKey($workflow->workspace_id)->lockForUpdate()->firstOrFail();

            $kept = array_column($plans, 'key');

            foreach ($existing as $key => $trigger) {
                if (! in_array($key, $kept, true)) {
                    $trigger->delete();
                }
            }

            usort($plans, fn (array $first, array $second): int => (int) $first['row']['active'] <=> (int) $second['row']['active']);

            foreach ($plans as $plan) {
                $this->upsert($workflow, $plan['key'], $plan['row'], $plan['wasOn'], $plan['trigger'], $actor);
            }
        });
    }

    /**
     * Get the trigger a step should have, or null: not a trigger, a manual one, or a reader whose switch is off.
     *
     * @param  array<string, mixed>  $config
     *
     * @return ?Row
     *
     * @throws WorkflowInvalid
     */
    private function rowFor(Workflow $workflow, string $key, string $type, array $config, ?Trigger $trigger, ?User $actor): ?array
    {
        $nodeType = TriggerNodeType::tryFrom($type);

        if ($nodeType instanceof TriggerNodeType) {
            if ($nodeType === TriggerNodeType::Manual) {
                return null;
            }

            return [
                'type' => match ($nodeType) {
                    TriggerNodeType::Schedule => TriggerType::Schedule,
                    TriggerNodeType::Webhook => TriggerType::Webhook,
                    TriggerNodeType::Polling => TriggerType::Polling,
                },
                'config' => $this->configFor($nodeType, $config),
                'credential_id' => $nodeType === TriggerNodeType::Polling ? $this->credentialId($workflow, $key, $config, $trigger, $actor) : null,
                'active' => $this->isOn('dedicated', $config),
                'switch' => 'dedicated',
            ];
        }

        $reader = $this->nodes->has($type) ? $this->nodes->resolve($type) : null;

        if (! $reader instanceof SupportsTriggerMode || ! $this->isOn('reader', $config)) {
            return null;
        }

        return [
            'type' => TriggerType::Polling,
            'config' => array_filter([
                'node_type' => $type,
                'node_config' => array_diff_key($config, array_flip(self::APP_TRIGGER_KEYS)),
                'poll_interval_minutes' => is_numeric($config['poll_interval_minutes'] ?? null) ? (int) $config['poll_interval_minutes'] : $reader->triggerPollMinutes(),
                ...array_intersect_key($config, array_flip([...self::RUN_CONTROL_KEYS, 'start_from'])),
            ], fn (mixed $value): bool => $value !== null && $value !== ''),
            'credential_id' => $this->credentialId($workflow, $key, $config, $trigger, $actor),
            'active' => true,
            'switch' => 'reader',
        ];
    }

    /**
     * Create or update one step's trigger; on or off changes only when the author flipped the switch since the last publish.
     *
     * @param  Row  $row
     *
     * @throws PlanLimitExceeded
     */
    private function upsert(Workflow $workflow, string $key, array $row, ?bool $wasOn, ?Trigger $trigger, ?User $actor): void
    {
        if (! $trigger instanceof Trigger) {
            $trigger = (new Trigger)->forceFill(['workspace_id' => $workflow->workspace_id, 'target_type' => 'workflow', 'target_id' => $workflow->id, 'trigger_node_key' => $key, 'is_active' => $row['active'], 'created_by' => $actor?->id]);
        } elseif ($wasOn !== $row['active']) {
            $trigger->forceFill(['is_active' => $row['active']]);

            if ($row['active']) {
                $trigger->forceFill(['consecutive_failure_count' => 0, 'consecutive_skip_count' => 0, 'disabled_reason' => null]);
            }
        }

        // A one-time run switched itself off when it fired; a new time switches it back on.
        if ($trigger->exists && $row['active'] && $row['type'] === TriggerType::Schedule && $trigger->disabled_reason === null && $trigger->isRescheduledBy($row['config'])) {
            $trigger->forceFill(['is_active' => true]);
        }

        $trigger->forceFill(['type' => $row['type'], 'config' => $row['config'], 'preset_key' => null, 'credential_id' => $row['credential_id']]);

        if (! $row['type']->usesToken()) {
            $trigger->token = null;
        } elseif ($trigger->token === null) {
            $trigger->token = Trigger::generateToken();
        }

        if ($trigger->is_active && (! $trigger->exists || ! $trigger->getOriginal('is_active'))) {
            $this->limits->assertCanCreate($workflow->workspace, PlanLimit::ActiveTriggers);
        }

        $trigger->save();
    }

    /**
     * Determine whether a step's switch is on: a trigger step unless switched off, a reader only when switched on.
     *
     * @param  array<string, mixed>  $config
     */
    private function isOn(string $switch, array $config): bool
    {
        return $switch === 'dedicated' ? ($config['activate'] ?? true) !== false : ($config['activate'] ?? false) === true;
    }

    /**
     * Get the settings a trigger step passes to its trigger: only what its type uses, with empty values dropped.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     */
    private function configFor(TriggerNodeType $type, array $config): array
    {
        $owned = array_intersect_key($config, array_flip(self::RUN_CONTROL_KEYS)) + match ($type) {
            TriggerNodeType::Schedule => ['cron' => $config['cron'] ?? null, 'run_once_at' => $config['run_once_at'] ?? null, 'timezone' => Timezones::canonical($config['timezone'] ?? null)],
            TriggerNodeType::Webhook => [
                'authentication' => $config['authentication'] ?? 'none',
                'header_name' => $config['header_name'] ?? null,
                'filters' => $config['filters'] ?? null,
                'response_mode' => $config['response_mode'] ?? null,
                'response_timeout_seconds' => $config['response_timeout_seconds'] ?? null,
                'pass_headers' => $config['pass_headers'] ?? null,
            ],
            TriggerNodeType::Polling => array_intersect_key($config, array_flip(self::POLLING_KEYS)),
            TriggerNodeType::Manual => [],
        };

        return array_filter($owned, fn (mixed $value): bool => ! in_array($value, [null, '', []], true));
    }

    /**
     * Determine whether a step would send its account somewhere its trigger didn't.
     *
     * @param  array<string, mixed>  $config
     */
    private function sendsElsewhere(array $config, string $credentialId, ?Trigger $trigger): bool
    {
        if (! $trigger instanceof Trigger || $trigger->credential_id !== $credentialId) {
            return true;
        }

        $before = $trigger->config ?? [];

        return isset($before['node_config'])
            ? $before['node_config'] != array_diff_key($config, array_flip(self::APP_TRIGGER_KEYS))
            : ($before['url'] ?? null) !== ($config['url'] ?? null);
    }

    /**
     * Get a polling step's account, which must be one the trigger's owner could pick: a team one or their own.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws WorkflowInvalid
     */
    private function credentialId(Workflow $workflow, string $key, array $config, ?Trigger $trigger, ?User $actor): ?string
    {
        $id = Cast::string($config['credential_id'] ?? '');

        if ($id === '') {
            return null;
        }

        $owner = $trigger->creator ?? $actor;
        $credential = ConnectorCredential::query()->where('workspace_id', $workflow->workspace_id)->whereKey($id)->first();
        // Whoever changes where an account is sent must be able to use that account themselves.
        $hidden = fn (?User $user): bool => $user instanceof User && $credential?->isVisibleTo($workflow->workspace, $user) !== true;

        if ($credential === null || $hidden($owner) || ($this->sendsElsewhere($config, $id, $trigger) && $hidden($actor))) {
            throw new WorkflowInvalid([new ValidationIssue('That account is not available. Pick another one.', $key, 'credential_id')]);
        }

        return $credential->id;
    }
}
