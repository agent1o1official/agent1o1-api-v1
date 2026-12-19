<?php

declare(strict_types=1);

namespace App\Rules\Triggers;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Triggers\WebhookAuthentication;
use App\Rules\SafeOutboundUrl;
use App\Services\Auth\Timezones;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Triggers\TriggerTargets;
use Closure;
use Cron\CronExpression;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

/** The rules for a trigger's settings, shared by creating and updating one. */
final class TriggerConfigRules
{
    /**
     * Get the rules for the settings, the account and the secret, adding the target kind's own keys.
     *
     * @return array<string, mixed>
     */
    public static function rules(?string $workspaceId, ?string $userId, ?string $targetType): array
    {
        [$minFailures, $maxFailures] = config()->array('triggers.max_failures_range');
        $target = $targetType === null ? null : resolve(TriggerTargets::class)->find($targetType);

        return [
            'config' => ['nullable', 'array'],
            'config.cron' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! CronExpression::isValidExpression($value)) {
                    $fail('The cron expression is not valid.');
                }
            }],
            'config.run_once_at' => ['nullable', 'date'],
            'config.timezone' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (Timezones::canonical($value) === null) {
                    $fail('The timezone is not valid.');
                }
            }],
            'config.url' => ['nullable', 'string', new SafeOutboundUrl],
            'config.method' => ['nullable', 'string', Rule::in(['get', 'post', 'GET', 'POST'])],
            'config.newest_first' => ['nullable', 'boolean'],
            'config.items_path' => ['nullable', 'string', 'max:255'],
            'config.id_path' => ['nullable', 'string', 'max:255'],
            'config.cursor_path' => ['nullable', 'string', 'max:255'],
            'config.cursor_param' => ['nullable', 'string', 'max:255'],
            'config.filters' => ['nullable', 'array'],
            'config.filters.*.source' => ['nullable', Rule::in(['payload', 'header'])],
            'config.filters.*.path' => ['required_with:config.filters', 'string', 'max:255'],
            'config.filters.*.operator' => ['nullable', 'string', 'max:32'],
            'config.filters.*.value' => ['nullable'],
            'config.node_type' => ['nullable', 'string', 'max:128'],
            'config.node_config' => ['nullable', 'array'],
            'config.poll_interval_minutes' => ['nullable', 'integer', 'between:1,1440'],
            'config.authentication' => ['nullable', Rule::enum(WebhookAuthentication::class)],
            'config.header_name' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'config.if_already_running' => ['nullable', 'string', Rule::in(['queue', 'skip'])],
            'config.start_from' => ['nullable', 'string', Rule::in(['now', 'beginning'])],
            'config.max_runs_per_minute' => ['nullable', 'integer', 'between:1,600'],
            'config.batch_seconds' => ['nullable', 'integer', 'between:5,3600'],
            'config.debounce_seconds' => ['nullable', 'integer', 'between:5,3600'],
            'config.storm_limit' => ['nullable', 'integer', 'between:10,10000'],
            'config.max_concurrent_runs' => ['nullable', 'integer', 'between:1,100'],
            'config.response_mode' => ['nullable', 'string', Rule::in(['immediate', 'wait'])],
            'config.response_timeout_seconds' => ['nullable', 'integer', 'between:1,'.config()->integer('triggers.max_sync_wait_seconds')],
            'config.pass_headers' => ['nullable', 'array', 'max:20'],
            'config.pass_headers.*' => ['string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'config.max_failures' => ['nullable', 'integer', 'between:'.Cast::int($minFailures).','.Cast::int($maxFailures)],
            ...($target?->configRules() ?? []),
            'is_active' => ['nullable', 'boolean'],
            'credential_id' => ['nullable', 'uuid', Rule::exists('connector_credentials', 'id')
                ->where('workspace_id', $workspaceId)
                ->whereNull('deleted_at')
                ->where(fn (Builder $credentials): Builder => $credentials->where('scope', ConnectorCredentialScope::Team->value)->orWhere('created_by', $userId))],
            'signing_secret' => ['nullable', 'string', 'max:255'],
        ];
    }
}
