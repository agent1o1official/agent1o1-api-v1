<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Enums\Notifications\NotificationCategory;
use App\Models\Auth\User;
use App\Models\Notifications\InboxNotification;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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

    /**
     * Get the user's notifications the request chose: by ids or all of them, in the category or workspace given ("none" is the account's own).
     *
     * @return MorphMany<InboxNotification, User>
     */
    public function chosen(User $user): MorphMany
    {
        $query = $user->notifications()->reorder();

        if (! $this->boolean('all')) {
            $query->whereKey($this->array('ids'));
        }

        if ($this->filled('category')) {
            $query->where('category', $this->string('category')->toString());
        }

        if ($this->filled('workspace_id')) {
            $workspaceId = $this->string('workspace_id')->toString();
            $workspaceId === 'none' ? $query->whereNull('workspace_id') : $query->where('workspace_id', $workspaceId);
        }

        return $query;
    }

    /** Treat mark-all-read as choosing every notification. */
    protected function prepareForValidation(): void
    {
        if ($this->routeIs('*.mark-all-read')) {
            $this->merge(['all' => true]);
        }
    }
}
