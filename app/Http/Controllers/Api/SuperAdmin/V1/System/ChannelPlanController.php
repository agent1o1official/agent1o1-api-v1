<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelStatus;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\ChannelSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** Set what a channel does by itself: pause when it keeps failing, and open at a set time. */
final readonly class ChannelPlanController
{
    public function __construct(private ChannelSettings $settings) {}

    /** Save it; a null status cancels the launch. */
    public function update(AdminRequest $request, string $channel): JsonResponse
    {
        /** @var array{auto_pause?: bool, scheduled_status?: ?string, scheduled_for?: ?string} $changes */
        $changes = $request->validate([
            'auto_pause' => ['sometimes', 'boolean:strict'],
            'scheduled_status' => ['sometimes', 'nullable', Rule::in([ChannelStatus::Enabled->value, ChannelStatus::Beta->value])],
            'scheduled_for' => ['required_with:scheduled_status', 'nullable', 'date', 'after:now'],
        ]);

        return ApiResponse::success($this->settings->plan($request->admin(), ChannelKind::from($channel), $changes)->toArray());
    }
}
