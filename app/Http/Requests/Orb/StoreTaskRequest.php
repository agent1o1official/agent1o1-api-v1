<?php

declare(strict_types=1);

namespace App\Http\Requests\Orb;

use App\Enums\Orb\TaskPreset;
use App\Models\Workspaces\Workspace;
use App\Rules\Orb\TaskEventRules;
use App\Rules\Triggers\ValidCron;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Tasks\TaskSchedules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validate adding a task, from scratch or from a preset such as the morning brief.
 *
 * @phpstan-import-type TaskEvent from TaskSchedules
 */
final class StoreTaskRequest extends FormRequest
{
    /**
     * Get the rules for a task's schedule.
     *
     * @return array<string, list<mixed>>
     */
    public static function scheduleRules(): array
    {
        return [
            'schedule' => ['nullable', 'array'],
            'schedule.cron' => ['nullable', 'string', new ValidCron],
            'schedule.run_once_at' => ['nullable', 'date', 'after:now'],
            'schedule.timezone' => ['nullable', 'timezone:all'],
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required_without:preset', 'nullable', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:10000'],
            'steps' => ['nullable', 'array', 'max:50'],
            'steps.*' => ['string', 'max:255'],
            'preset' => ['nullable', Rule::enum(TaskPreset::class)],
            'quiet' => ['nullable', 'boolean'],
            'start' => ['sometimes', 'boolean'],
            'options' => ['sometimes', 'nullable', 'array:minutes_before,external_only,sources'],
            'options.sources' => ['sometimes', 'nullable', 'array', 'max:20'],
            'options.sources.*' => ['string', 'distinct', 'max:64', 'exists:connectors,key'],
            'options.minutes_before' => ['sometimes', 'integer', 'min:5', 'max:240'],
            'options.external_only' => ['sometimes', 'boolean'],
            ...self::scheduleRules(),
            ...TaskEventRules::rules(Cast::string($this->route('workspace') instanceof Workspace ? $this->route('workspace')->id : ''), Cast::string($this->user()?->getAuthIdentifier())),
        ];
    }

    /**
     * Get the schedule asked for, or null for none.
     *
     * @return ?array{cron?: ?string, run_once_at?: ?string, timezone?: ?string}
     */
    public function schedule(): ?array
    {
        if (! $this->filled('schedule')) {
            return null;
        }

        /** @var array{cron?: ?string, run_once_at?: ?string, timezone?: ?string} */
        return $this->safe()->array('schedule');
    }

    /**
     * Get the event asked for, or null for none.
     *
     * @return ?TaskEvent
     */
    public function event(): ?array
    {
        if (! $this->filled('event')) {
            return null;
        }

        /** @var TaskEvent */
        return $this->safe()->array('event');
    }
}
