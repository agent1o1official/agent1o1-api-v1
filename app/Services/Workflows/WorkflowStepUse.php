<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Contracts\Integrations\ReportsStepUse;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\Secret;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Secrets\SecretResolver;
use Closure;

/**
 * Report the workflows whose steps use an app, a connected account or a secret.
 *
 * Both the draft and the published version count, since either stops working. A step in both counts once.
 */
final readonly class WorkflowStepUse implements ReportsStepUse
{
    public function __construct(
        private SecretResolver $secrets,
    ) {}

    /**
     * List the workflows with steps of the given node types.
     *
     * @param  list<string>  $nodeTypes
     *
     * @return list<array{id: string, name: string, count: int, without_account: int, is_live: bool}>
     */
    public function ofNodes(Workspace $workspace, array $nodeTypes): array
    {
        return array_map(fn (array $use): array => [
            'id' => $use['workflow']->id,
            'name' => $use['workflow']->name,
            'count' => count($use['steps']),
            'without_account' => count(array_filter($use['steps'], $this->picksNoAccount(...))),
            'is_live' => $use['is_live'],
        ], $this->matching($workspace->id, fn (string $type): bool => in_array($type, $nodeTypes, true)));
    }

    /**
     * List the workflows with steps whose settings reference the secret.
     *
     * @return list<array{id: string, name: string, count: int, is_live: bool}>
     */
    public function ofSecret(Secret $secret): array
    {
        return array_map(fn (array $use): array => [
            'id' => $use['workflow']->id,
            'name' => $use['workflow']->name,
            'count' => count($use['steps']),
            'is_live' => $use['is_live'],
        ], $this->matching($secret->workspace_id, fn (string $type, array $config): bool => in_array($secret->key, $this->secrets->referencedKeys($config), true)));
    }

    /**
     * List the workflows with steps that pin a connected account.
     *
     * @return list<array{id: string, name: string, count: int}>
     */
    public function pinning(ConnectorCredential $credential): array
    {
        return array_map(fn (array $use): array => [
            'id' => $use['workflow']->id,
            'name' => $use['workflow']->name,
            'count' => count($use['steps']),
        ], $this->matching($credential->workspace_id, fn (string $type, array $config): bool => ($config['credential_id'] ?? null) === $credential->id));
    }

    /**
     * Get the workflows with matching steps by name, with each step's settings in the draft and the published version.
     *
     * @param  Closure(string, array<string, mixed>): bool  $matches
     *
     * @return list<array{workflow: Workflow, steps: array<string, list<array<string, mixed>>>, is_live: bool}>
     */
    private function matching(string $workspaceId, Closure $matches): array
    {
        $uses = [];

        foreach (Workflow::query()->where('workspace_id', $workspaceId)->visible()->with(['nodes', 'currentVersion'])->lazyById(50) as $workflow) {
            $draft = $workflow->nodes->map(fn (WorkflowNode $node): array => ['key' => $node->key, 'type' => $node->type, 'config' => $node->config ?? []])->all();
            $published = $workflow->currentVersion?->editorGraph()['nodes'] ?? [];
            $steps = [];

            foreach ([...$draft, ...$published] as $node) {
                if ($matches($node['type'], $node['config'])) {
                    $steps[$node['key']][] = $node['config'];
                }
            }

            if ($steps !== []) {
                $uses[] = ['workflow' => $workflow, 'steps' => $steps, 'is_live' => array_any($published, fn (array $node): bool => $matches($node['type'], $node['config']))];
            }
        }

        usort($uses, fn (array $a, array $b): int => strnatcasecmp($a['workflow']->name, $b['workflow']->name));

        return $uses;
    }

    /**
     * Determine whether a step leaves its account to the default, in the draft or the published version.
     *
     * @param  list<array<string, mixed>>  $configs
     */
    private function picksNoAccount(array $configs): bool
    {
        return array_any($configs, fn (array $config): bool => blank($config['credential_id'] ?? null));
    }
}
