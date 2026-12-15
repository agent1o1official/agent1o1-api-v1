<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Rules\Artifacts\MessageFiles;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a message to an agent: its text, files, a skill picked for it, and the earlier message it edits or retries. */
final class SendAgentMessageRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'text' => ['required_without_all:files,attachments', 'nullable', 'string', 'max:20000'],
            'skill_id' => ['nullable', 'uuid'],
            'replaces_message_id' => ['nullable', 'uuid'],
            ...MessageFiles::rules(),
        ];
    }
}
