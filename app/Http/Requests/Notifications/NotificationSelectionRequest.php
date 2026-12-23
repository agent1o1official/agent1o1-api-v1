<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Data\Notifications\NotificationSelection;
use App\Enums\Notifications\NotificationCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ConditionalRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate which notifications to act on: by ids, or all of them, optionally in one category or workspace. */
final class NotificationSelectionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|ConditionalRules|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required_without:all', 'array', 'max:500'],
            'ids.*' => ['uuid'],
            'all' => ['sometimes', 'boolean'],
            'category' => ['sometimes', Rule::enum(NotificationCategory::class)],
            'workspace_id' => ['sometimes', 'string', Rule::when($this->input('workspace_id') !== 'none', ['uuid'])],
        ];
    }

    /** Turn the input into a selection; the workspace "none" is the account's own notifications. */
    public function toData(): NotificationSelection
    {
        $workspaceId = $this->string('workspace_id')->toString();

        return new NotificationSelection(
            ids: array_values(array_filter($this->array('ids'), is_string(...))),
            all: $this->boolean('all'),
            category: $this->enum('category', NotificationCategory::class),
            workspaceId: in_array($workspaceId, ['', 'none'], true) ? null : $workspaceId,
            accountOnly: $workspaceId === 'none',
        );
    }

    /** Treat mark-all-read as choosing every notification. */
    protected function prepareForValidation(): void
    {
        if ($this->routeIs('*.mark-all-read')) {
            $this->merge(['all' => true]);
        }
    }
}
