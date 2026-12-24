<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Models\Notifications\ChangelogEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/** Validate the changelog list's filters: category, area, pinned only and a text search. */
final class IndexChangelogRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, In|string>>
     */
    public function rules(): array
    {
        return [
            'category' => ['sometimes', Rule::in(array_keys(ChangelogEntry::CATEGORIES))],
            'area' => ['sometimes', Rule::in(config()->array('broadcasts.changelog_areas'))],
            'pinned' => ['sometimes', 'boolean'],
            'q' => ['sometimes', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    /**
     * Narrow the entries to the filters given.
     *
     * @param  Builder<ChangelogEntry>  $query
     *
     * @return Builder<ChangelogEntry>
     */
    public function filter(Builder $query): Builder
    {
        return $query
            ->when($this->filled('category'), fn (Builder $inner): Builder => $inner->where('category', $this->string('category')->toString()))
            ->when($this->filled('area'), fn (Builder $inner): Builder => $inner->whereJsonContains('areas', $this->string('area')->toString()))
            ->when($this->boolean('pinned'), fn (Builder $inner): Builder => $inner->where('is_pinned', true))
            ->when($this->filled('q'), function (Builder $inner): void {
                $term = '%'.addcslashes($this->string('q')->trim()->toString(), '\\%_').'%';
                $inner->where(fn (Builder $match): Builder => $match->where('title', 'like', $term)->orWhere('summary', 'like', $term)->orWhere('body', 'like', $term));
            });
    }
}
