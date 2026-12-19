<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Enums\Notifications\NotificationCategory;
use App\Enums\Notifications\NotificationSeverity;
use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;

/** Validate a routing rule: a channel of the workspace, and an event, a category, or neither for everything. */
final class StoreNotificationRouteRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|Exists|string>>
     */
    public function rules(): array
    {
        $workspace = $this->route('workspace');
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : '';
        $creating = $this->isMethod('post');

        return [
            'notification_channel_id' => [$creating ? 'required' : 'sometimes', 'uuid', Rule::exists('notification_channels', 'id')->where('workspace_id', $workspaceId)],
            'event_key' => ['sometimes', 'nullable', 'prohibits:category', Rule::enum(NotificationType::class)],
            'category' => ['sometimes', 'nullable', Rule::enum(NotificationCategory::class)],
            'min_severity' => ['sometimes', 'nullable', Rule::enum(NotificationSeverity::class)],
        ];
    }
}
