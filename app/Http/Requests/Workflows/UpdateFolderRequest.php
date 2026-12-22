<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Enums\Workflows\FolderType;
use App\Models\Workflows\Folder;
use App\Rules\Workflows\WorkspaceFolder;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Validate changes to a folder. */
final class UpdateFolderRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $folder = $this->route('folder');

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'parent_id' => ['sometimes', 'nullable', 'uuid', Rule::notIn($folder instanceof Folder ? [$folder->id] : []), WorkspaceFolder::of($this->route('workspace'), $folder instanceof Folder ? $folder->type : FolderType::Workflow), $this->outsideItself($folder)],
            'position' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    /** Get the rule that a folder is never moved inside its own sub-folders, which would hide them all. */
    private function outsideItself(mixed $folder): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($folder): void {
            $seen = [];

            while ($folder instanceof Folder && is_string($value) && Str::isUuid($value) && ! isset($seen[$value])) {
                if ($value === $folder->id) {
                    $fail("A folder can't be moved inside itself.");

                    return;
                }

                $seen[$value] = true;
                $value = Folder::query()->whereKey($value)->value('parent_id');
            }
        };
    }
}
