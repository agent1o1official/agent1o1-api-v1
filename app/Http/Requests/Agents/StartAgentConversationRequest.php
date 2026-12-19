<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Rules\Artifacts\MessageFiles;
use Illuminate\Foundation\Http\FormRequest;

/** Validate starting a conversation with an agent, optionally with a first message and files. */
final class StartAgentConversationRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'draft' => ['sometimes', 'boolean'],
            'text' => ['nullable', 'string', 'max:20000'],
            ...MessageFiles::rules(),
        ];
    }
}
