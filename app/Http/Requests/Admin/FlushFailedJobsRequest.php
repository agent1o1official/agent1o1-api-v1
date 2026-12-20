<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Validator;
use Override;

/** Validate forgetting failed jobs in bulk: a filter, or "everything" said out loud, plus a reason and a fresh code. */
final class FlushFailedJobsRequest extends StepUpRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'queue' => ['sometimes', 'nullable', 'string', 'max:255'],
            'older_than_hours' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'everything' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get the checks that run after validation.
     *
     * @return list<callable(Validator): void>
     */
    #[Override]
    public function after(): array
    {
        return [$this->requireFilterOrEverything(...), ...parent::after()];
    }

    /** Add an error when nothing narrows the flush and "everything" was not asked for, so one empty request can't wipe every failed job. */
    private function requireFilterOrEverything(Validator $validator): void
    {
        if ($validator->errors()->isEmpty() && ! $this->filled('queue') && ! $this->filled('older_than_hours') && ! $this->boolean('everything')) {
            $validator->errors()->add('everything', 'Give a filter, or set "everything" to true to delete every failed job.');
        }
    }
}
