<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelStatus;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\ChangelogEntry;
use App\Services\Admin\System\ChannelSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** Set what a channel does by itself: pause when it keeps failing, open at a set time with its changelog entry, and cap agents' monthly credits by default. */
final readonly class ChannelPlanController
{
    public function __construct(private ChannelSettings $settings) {}

    /** Save it; a null status cancels the launch. */
    public function update(AdminRequest $request, string $channel): JsonResponse
    {
        /** @var array{auto_pause?: bool, scheduled_status?: ?string, scheduled_for?: ?string, show_launch_date?: bool, default_monthly_credits?: ?int, launch_changelog_entry_id?: ?string} $changes */
        $changes = $request->validate([
            'auto_pause' => ['sometimes', 'boolean:strict'],
            'scheduled_status' => ['sometimes', 'nullable', Rule::in([ChannelStatus::Enabled->value, ChannelStatus::Beta->value])],
            'scheduled_for' => ['required_with:scheduled_status', 'nullable', 'date', 'after:now'],
            'show_launch_date' => ['sometimes', 'boolean:strict'],
            'default_monthly_credits' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'launch_changelog_entry_id' => ['sometimes', 'nullable', 'uuid', Rule::exists((new ChangelogEntry)->getTable(), 'id')],
        ]);

        return ApiResponse::success($this->settings->plan($request->admin(), ChannelKind::from($channel), $changes)->toArray());
    }
}
