<?php

declare(strict_types=1);

namespace App\Http\Requests\Pages;

use App\Enums\Pages\PageAccess;
use App\Enums\Pages\PageBlockType;
use App\Models\Workspaces\Workspace;
use App\Services\Pages\PageSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate changing a page: its draft, version B, sharing and limits; send the revision you loaded to save a draft safely. */
final class UpdatePageRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Workspace $workspace */
        $workspace = $this->route('workspace');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'workflow_id' => ['sometimes', 'required', 'uuid', Rule::exists('workflows', 'id')->where(fn (Builder $query): Builder => $query->where('workspace_id', $workspace->id)->whereNull('deleted_at'))],
            'content' => ['sometimes', 'required', 'array'],
            'content.blocks' => ['present_with:content', 'array', 'max:'.PageSchema::MAX_BLOCKS],
            'content.blocks.*' => ['array'],
            'content.blocks.*.id' => ['required', 'string', 'max:64'],
            'content.blocks.*.type' => ['required', Rule::enum(PageBlockType::class)],
            'content.blocks.*.width' => ['nullable', Rule::in(PageSchema::WIDTHS)],
            'content.blocks.*.props' => ['nullable', 'array'],
            'content.blocks.*.children' => ['nullable', 'array'],
            'content.theme' => ['nullable', 'array'],
            'variant_content' => ['sometimes', 'required', 'array'],
            'variant_content.blocks' => ['present_with:variant_content', 'array', 'max:'.PageSchema::MAX_BLOCKS],
            'variant_content.theme' => ['nullable', 'array'],
            'variant_split' => ['sometimes', 'integer', 'min:1', 'max:99'],
            'base_revision' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'access' => ['sometimes', 'required', Rule::enum(PageAccess::class)],
            'password' => ['sometimes', 'nullable', 'string', 'min:6', 'max:200'],
            'is_enabled' => ['sometimes', 'boolean'],
            'max_runs_per_day' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'share_title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'share_description' => ['sometimes', 'nullable', 'string', 'max:300'],
            'share_image_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'hide_from_search' => ['sometimes', 'boolean'],
        ];
    }
}
