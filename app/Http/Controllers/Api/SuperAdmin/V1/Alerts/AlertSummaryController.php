<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Alerts;

use App\Enums\Admin\AlertStatus;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\AlertEvent;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/** Sum up alerts: how many are open by severity, how fast they get acknowledged, and which rules make the most noise. */
final readonly class AlertSummaryController
{
    private const int NOISIEST = 10;

    /** Show it, over the last given days. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:365']]);
        $days = $request->integer('days', 30);
        $recent = AlertEvent::query()->with('rule')->where('first_fired_at', '>=', now()->subDays($days))->get();
        $active = AlertEvent::query()->where('status', '!=', AlertStatus::Resolved)->get(['severity', 'status']);
        $acknowledgeSeconds = $recent->filter(fn (AlertEvent $event): bool => $event->acknowledged_at !== null)
            ->map(fn (AlertEvent $event): int => (int) $event->first_fired_at->diffInSeconds($event->acknowledged_at, true));

        return ApiResponse::success([
            'window_days' => $days,
            'open' => [
                'total' => $active->count(),
                'unacknowledged' => $active->where('status', AlertStatus::Open)->count(),
                'by_severity' => $active->countBy(fn (AlertEvent $event): string => $event->severity->value)->all(),
            ],
            'mean_seconds_to_acknowledge' => $acknowledgeSeconds->isEmpty() ? null : (int) round((float) $acknowledgeSeconds->avg()),
            'events_in_window' => $recent->count(),
            'noisiest_rules' => $recent->groupBy('alert_rule_id')->map(fn (Collection $events): array => [
                'rule' => $events->first()?->rule?->getAttribute('key'),
                'name' => $events->first()?->rule?->getAttribute('name'),
                'events' => $events->count(),
                'fires' => Cast::int($events->sum('occurrences')),
                'never_acted_on' => $events->filter(fn (AlertEvent $event): bool => $event->status === AlertStatus::Resolved && $event->acknowledged_at === null)->count(),
            ])->sortByDesc('fires')->values()->take(self::NOISIEST)->all(),
        ]);
    }
}
