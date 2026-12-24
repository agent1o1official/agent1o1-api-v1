<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Notifications\Announcement;
use Illuminate\Validation\Rule;
use Override;

/** Validate an in-app announcement. */
final class AnnouncementRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $required = $this->route('announcement') instanceof Announcement ? 'sometimes' : 'required';

        return [
            'type' => ['sometimes', Rule::in(['banner', 'maintenance'])],
            'severity' => ['sometimes', Rule::in(['info', 'warning', 'critical'])],
            'title' => [$required, 'string', 'max:160'],
            'body' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'cta_label' => ['sometimes', 'nullable', 'string', 'max:40'],
            'cta_url' => ['sometimes', 'nullable', 'url:https', 'max:2048'],
            'dismissible' => ['sometimes', 'boolean'],
            'blocks_writes' => ['sometimes', 'boolean', 'prohibited_unless:type,maintenance'],
            'read_only_message' => ['sometimes', 'nullable', 'string', 'max:300'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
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
