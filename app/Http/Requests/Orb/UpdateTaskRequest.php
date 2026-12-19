<?php

declare(strict_types=1);

namespace App\Http\Requests\Orb;

use App\Enums\Orb\TaskStatus;
use App\Models\Workspaces\Workspace;
use App\Rules\Orb\TaskEventRules;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Tasks\TaskSchedules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validate changing a task; sending schedule or event as null clears it.
 *
 * @phpstan-import-type TaskEvent from TaskSchedules
 */
final class UpdateTaskRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status' => ['sometimes', Rule::enum(TaskStatus::class)],
            'needs_input' => ['sometimes', 'boolean'],
            'quiet' => ['sometimes', 'boolean'],
            'options' => ['sometimes', 'nullable', 'array:minutes_before,external_only,sources'],
            'options.sources' => ['sometimes', 'nullable', 'array', 'max:20'],
            'options.sources.*' => ['string', 'distinct', 'max:64', 'exists:connectors,key'],
            'options.minutes_before' => ['sometimes', 'integer', 'min:5', 'max:240'],
            'options.external_only' => ['sometimes', 'boolean'],
            ...StoreTaskRequest::scheduleRules(),
            ...TaskEventRules::rules(Cast::string($this->route('workspace') instanceof Workspace ? $this->route('workspace')->id : ''), Cast::string($this->user()?->getAuthIdentifier())),
        ];
    }

    /**
     * Get the changes for UpdateTask.
     *
     * @return array{title?: string, instructions?: ?string, status?: TaskStatus, needs_input?: bool, quiet?: bool, options?: ?array<string, mixed>, schedule?: ?array{cron?: ?string, run_once_at?: ?string, timezone?: ?string}, event?: ?TaskEvent}
     */
    public function changes(): array
    {
        $changes = [];

        if ($this->has('options')) {
            $changes['options'] = $this->filled('options') ? Cast::array($this->validated('options')) : null;
        }

        if ($this->has('title')) {
            $changes['title'] = $this->string('title')->toString();
        }

        if ($this->has('instructions')) {
            $changes['instructions'] = $this->filled('instructions') ? $this->string('instructions')->toString() : null;
        }

        if ($this->has('status')) {
            $changes['status'] = $this->enum('status', TaskStatus::class) ?? TaskStatus::Active;
        }

        foreach (['needs_input', 'quiet'] as $flag) {
            if ($this->has($flag)) {
                $changes[$flag] = $this->boolean($flag);
            }
        }

        if ($this->exists('schedule')) {
            /** @var ?array{cron?: ?string, run_once_at?: ?string, timezone?: ?string} $schedule */
            $schedule = $this->filled('schedule') ? $this->safe()->array('schedule') : null;
            $changes['schedule'] = $schedule;
        }

        if ($this->exists('event')) {
            /** @var ?TaskEvent $event */
            $event = $this->filled('event') ? $this->safe()->array('event') : null;
            $changes['event'] = $event;
        }

        return $changes;
    }
}
