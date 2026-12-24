<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Enums\Channels\ChannelBadge;
use App\Enums\Channels\ChannelKind;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Services\Admin\System\ChannelSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** Set how a channel is listed in the app: its tagline, what is coming, a badge and its place, and which plans may use it. */
final readonly class ChannelListingController
{
    public function __construct(private ChannelSettings $settings) {}

    /** Save it; an empty plan list opens it to every plan. */
    public function update(AdminRequest $request, string $channel): JsonResponse
    {
        /** @var array<string, mixed> $changes */
        $changes = $request->validate([
            'allowed_plan_ids' => ['sometimes', 'nullable', 'array'],
            'allowed_plan_ids.*' => ['uuid', 'distinct', Rule::exists((new Plan)->getTable(), 'id')],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'planned' => ['sometimes', 'nullable', 'array', 'max:10'],
            'planned.*' => ['string', 'max:120'],
            'badge' => ['sometimes', 'nullable', Rule::enum(ChannelBadge::class)],
            'badge_until' => ['sometimes', 'nullable', 'date', 'after:now'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        if (($changes['allowed_plan_ids'] ?? null) === []) {
            $changes['allowed_plan_ids'] = null;
        }

        return ApiResponse::success($this->settings->list($request->admin(), ChannelKind::from($channel), $changes)->toArray());
    }
}
