<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Validate a visitor's message: text, files, or both. */
final class VisitorMessageRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'message' => ['required_without:attachments', 'nullable', 'string', 'max:'.config()->integer('channels.web.max_message_chars')],
            'attachments' => ['sometimes', 'array', 'min:1', 'max:'.config()->integer('channels.web.files_per_message')],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,gif,webp,pdf,txt,csv,md,docx,xlsx,pptx,odt,ods', 'max:'.config()->integer('channels.web.max_file_kilobytes')],
        ];
    }

    /**
     * Get the files sent.
     *
     * @return list<UploadedFile>
     */
    public function attachedFiles(): array
    {
        $files = $this->file('attachments');

        return is_array($files) ? array_values($files) : [];
    }
}
