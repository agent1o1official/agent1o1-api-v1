<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Enums\Workflows\FolderType;
use App\Rules\Workflows\WorkspaceFolder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a new folder. */
final class StoreFolderRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(FolderType::class)],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'parent_id' => ['nullable', 'uuid', WorkspaceFolder::of($this->route('workspace'), $this->enum('type', FolderType::class) ?? FolderType::Workflow)],
            'position' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
