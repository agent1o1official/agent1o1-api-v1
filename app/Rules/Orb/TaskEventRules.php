<?php

declare(strict_types=1);

namespace App\Rules\Orb;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Orb\Tasks\TaskSchedules;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

/** The rules for the event an Orb task runs on: a call to its own webhook, or something new in an app the member can use. */
final class TaskEventRules
{
    /**
     * Get the rules.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $workspaceId, string $userId): array
    {
        return [
            'event' => ['nullable', 'array:type,node_type,node_config,credential_id,poll_interval_minutes', 'prohibits:schedule'],
            'event.type' => ['required_with:event', Rule::in([TaskSchedules::WEBHOOK, TaskSchedules::APP])],
            'event.node_type' => ['required_if:event.type,'.TaskSchedules::APP, 'nullable', 'string', 'max:128', function (string $attribute, mixed $value, Closure $fail): void {
                $registry = resolve(NodeRegistry::class);

                if (! is_string($value) || ! $registry->has($value) || ! $registry->resolve($value) instanceof SupportsTriggerMode) {
                    $fail('That app action can\'t start a task.');
                }
            }],
            'event.node_config' => ['nullable', 'array'],
            'event.credential_id' => ['nullable', 'uuid', Rule::exists('connector_credentials', 'id')
                ->where('workspace_id', $workspaceId)
                ->whereNull('deleted_at')
                ->where(fn (Builder $accounts): Builder => $accounts->where('scope', ConnectorCredentialScope::Team->value)->orWhere('created_by', $userId))],
            'event.poll_interval_minutes' => ['nullable', 'integer', 'between:1,1440'],
        ];
    }
}
