<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Alerts;

use App\Enums\Admin\AlertStatus;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\AlertEvent;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** List alert events, show one, and acknowledge or resolve one. */
final readonly class AlertEventController
{
    public function __construct(private AdminAudit $audit) {}

    /** List them, newest first, open ones by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['open', 'acknowledged', 'resolved', 'active', 'all'])]]);
        $status = $request->string('status', 'active')->toString();
        $events = AlertEvent::query()->with('rule')
            ->when($status === 'active', fn (Builder $query): Builder => $query->where('status', '!=', AlertStatus::Resolved))
            ->unless(in_array($status, ['active', 'all'], true), fn (Builder $query): Builder => $query->where('status', $status))
            ->latest('last_fired_at')->paginate($request->perPage());

        return ApiResponse::success(['data' => array_values(array_map(fn (AlertEvent $event): array => [...$event->toArray(), 'rule' => $event->rule?->only(['key', 'name'])], $events->items())), 'total' => $events->total()]);
    }

    /** Show one with its rule. */
    public function show(AlertEvent $event): JsonResponse
    {
        return ApiResponse::success([...$event->toArray(), 'rule' => $event->rule?->only(['key', 'name'])]);
    }

    /** Acknowledge one, or resolve it by hand. */
    public function update(AdminRequest $request, AlertEvent $event): JsonResponse
    {
        $request->validate(['status' => ['required', Rule::in(['acknowledged', 'resolved'])]]);
        $status = AlertStatus::from($request->string('status')->toString());
        $event->update($status === AlertStatus::Acknowledged ? ['status' => $status, 'acknowledged_by' => $request->admin()->id, 'acknowledged_at' => now()] : ['status' => $status, 'resolved_at' => now()]);
        $this->audit->record($request->admin(), "alerts.event.{$status->value}", $event, null, ['title' => $event->getAttribute('title')]);

        return ApiResponse::success($event->toArray());
    }
}
