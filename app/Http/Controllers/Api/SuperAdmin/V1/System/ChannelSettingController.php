<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelStatus;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Channels\ChannelStatusChange;
use App\Services\Admin\System\ChannelSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** List channels with their status and use, show one with its history, and switch one. */
final readonly class ChannelSettingController
{
    public function __construct(private ChannelSettings $settings) {}

    /** List them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->overview());
    }

    /** Show one with its status history. */
    public function show(string $channel): JsonResponse
    {
        $kind = ChannelKind::from($channel);

        return ApiResponse::success([...$this->settings->impact($kind), 'kind' => $kind->value, 'history' => ChannelStatusChange::query()->where('kind', $kind->value)->latest()->limit(50)->get()->toArray()]);
    }

    /** Change its status or note. */
    public function update(ReasonRequest $request, string $channel): JsonResponse
    {
        $request->validate(['status' => ['required', Rule::enum(ChannelStatus::class)], 'message' => ['nullable', 'string', 'max:300']]);

        return ApiResponse::success($this->settings->change($request->admin(), ChannelKind::from($channel), ChannelStatus::from($request->string('status')->toString()), $request->filled('message') ? $request->string('message')->toString() : null, $request->reason())->toArray());
    }
}
