<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelStatus;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Channels\ChannelInterest;
use App\Models\Channels\ChannelSetting;
use App\Services\Admin\System\ChannelSettings;
use Illuminate\Http\JsonResponse;

/** List the people waiting on a channel, and tell them it opened. */
final readonly class ChannelInterestController
{
    public function __construct(private ChannelSettings $settings) {}

    /** List them. */
    public function index(string $channel): JsonResponse
    {
        return ApiResponse::success(ChannelInterest::query()->where('kind', ChannelKind::from($channel)->value)->latest()->limit(500)->get()->toArray());
    }

    /** Tell everyone still waiting, if the channel is open to them. */
    public function store(AdminRequest $request, string $channel): JsonResponse
    {
        $kind = ChannelKind::from($channel);
        $status = ChannelSetting::query()->where('kind', $kind->value)->first()->status ?? ChannelStatus::Enabled;

        return ApiResponse::success(['told' => in_array($status, [ChannelStatus::Enabled, ChannelStatus::Beta], true) ? $this->settings->notifyWaiting($kind, $status) : 0]);
    }
}
