<?php

declare(strict_types=1);

namespace App\Http\Requests\Orb;

use App\Rules\Artifacts\MessageFiles;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a message to Orb, with the files and topic it goes with. */
final class SendMessageRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'text' => ['required_without_all:files,attachments', 'nullable', 'string', 'max:20000'],
            'topic_id' => ['nullable', 'uuid'],
            ...MessageFiles::rules(),
        ];
    }
}
