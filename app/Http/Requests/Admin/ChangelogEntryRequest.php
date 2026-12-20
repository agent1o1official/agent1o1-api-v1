<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Notifications\ChangelogEntry;
use Illuminate\Validation\Rule;
use Override;

/** Validate a changelog entry. */
final class ChangelogEntryRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $entry = $this->route('entry');
        $required = $entry instanceof ChangelogEntry ? 'sometimes' : 'required';

        return [
            'slug' => [$entry instanceof ChangelogEntry && $entry->published_at !== null ? 'prohibited' : 'sometimes', 'string', 'max:120', 'alpha_dash', Rule::unique('changelog_entries', 'slug')->ignore($entry instanceof ChangelogEntry ? $entry->id : null)],
            'version' => ['sometimes', 'nullable', 'string', 'max:40'],
            'title' => [$required, 'string', 'max:160'],
            'summary' => [$required, 'string', 'max:500'],
            'body' => [$required, 'string', 'max:50000'],
            'cover_image_url' => ['sometimes', 'nullable', 'url:https', 'max:2048'],
            'category' => ['sometimes', Rule::in(array_keys(ChangelogEntry::CATEGORIES))],
            'visibility' => ['sometimes', Rule::in(['public', 'authenticated'])],
            'is_pinned' => ['sometimes', 'boolean'],
            'is_major' => ['sometimes', 'boolean'],
            'areas' => ['sometimes', 'nullable', 'array'],
            'areas.*' => [Rule::in(config()->array('broadcasts.changelog_areas'))],
            ...$this->audienceRules(),
        ];
    }

    /**
     * Get the details given.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->validated();
    }
}
