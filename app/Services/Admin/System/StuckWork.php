<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Triggers\TriggerEventStatus;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Triggers\TriggerEvent;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Work that should have finished but hasn't: long-running runs, waits past their deadline, and trigger events never picked up. */
final readonly class StuckWork
{
    /**
     * Report it.
     *
     * @return array{total: int, groups: array<string, array{label: string, count: int, oldest_at: ?string, sample_ids: list<string>}>}
     */
    public function report(): array
    {
        $groups = [
            'runs' => $this->group('Runs still running', Run::query()->where('status', RunStatus::Running)->where('started_at', '<', now()->subMinutes(config()->integer('super_admin_health.stuck.runs_after_minutes'))), 'started_at'),
            'expired_waits' => $this->group('Waits past their callback deadline', NodeRun::query()->where('status', NodeRunStatus::AwaitingCallback)->where('callback_expires_at', '<', now()->subMinutes(5)), 'callback_expires_at'),
            'trigger_events' => $this->group('Trigger events never processed', TriggerEvent::query()->where('status', TriggerEventStatus::Queued)->where('created_at', '<', now()->subMinutes(config()->integer('super_admin_health.stuck.trigger_events_after_minutes'))), 'created_at'),
        ];

        return ['total' => array_sum(array_column($groups, 'count')), 'groups' => $groups];
    }

    /**
     * Count one group, with its oldest time and some ids.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     *
     * @return array{label: string, count: int, oldest_at: ?string, sample_ids: list<string>}
     */
    private function group(string $label, Builder $query, string $column): array
    {
        $oldest = (clone $query)->min($column);

        return [
            'label' => $label,
            'count' => (clone $query)->count(),
            'oldest_at' => is_string($oldest) ? CarbonImmutable::parse($oldest)->toIso8601String() : null,
            'sample_ids' => Cast::strings((clone $query)->orderBy($column)->limit(10)->pluck('id')->all()),
        ];
    }
}
