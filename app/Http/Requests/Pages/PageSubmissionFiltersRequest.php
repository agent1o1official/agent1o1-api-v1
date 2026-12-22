<?php

declare(strict_types=1);

namespace App\Http\Requests\Pages;

use App\Services\Pages\PageInsights;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate which of a page's submissions to list or export. */
final class PageSubmissionFiltersRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::in(array_keys(PageInsights::STATUSES))],
            'variant' => ['sometimes', Rule::in(['a', 'b'])],
            'include_tests' => ['sometimes', 'boolean'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
        ];
    }

    /**
     * Get the filters given; tests are included unless left out.
     *
     * @return array{status: ?string, variant: ?string, include_tests: bool, from: ?string, to: ?string}
     */
    public function filters(): array
    {
        return [
            'status' => $this->filled('status') ? $this->string('status')->toString() : null,
            'variant' => $this->filled('variant') ? $this->string('variant')->toString() : null,
            'include_tests' => $this->boolean('include_tests', true),
            'from' => $this->filled('from') ? $this->string('from')->toString() : null,
            'to' => $this->filled('to') ? $this->string('to')->toString() : null,
        ];
    }
}
