<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Billing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\WebhookFailure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** List the payment gateway events billing failed to handle. */
final readonly class WebhookFailureController
{
    /** List them, unresolved by default, newest first; payloads are left out. */
    public function index(AdminRequest $request): JsonResponse
    {
        $page = WebhookFailure::query()
            ->unless($request->boolean('all'), fn (Builder $query): Builder => $query->whereNull('resolved_at'))
            ->when($request->filled('gateway'), fn (Builder $query): Builder => $query->where('gateway', $request->string('gateway')->toString()))
            ->latest('last_failed_at')->paginate($request->perPage());

        return ApiResponse::success(['data' => array_values(array_map(fn (WebhookFailure $failure): array => $failure->only(['id', 'gateway', 'event_id', 'type', 'error', 'attempts', 'first_failed_at', 'last_failed_at', 'resolved_at']), $page->items())), 'total' => $page->total()]);
    }
}
