<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Integrations\Connector;
use App\Models\Integrations\CustomNode;
use App\Models\Integrations\NodeCategory;
use App\Models\Templates\Template;
use Illuminate\Validation\Rule;
use Override;

/** Validate a change to a catalogue item; which fields may change depends on the item. */
final class CatalogChangeRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $display = ['name' => ['sometimes', 'string', 'max:80'], 'description' => ['sometimes', 'nullable', 'string', 'max:1000'], 'icon' => ['sometimes', 'nullable', 'string', 'max:80'], 'color' => ['sometimes', 'nullable', 'string', 'max:20'], 'sort_order' => ['sometimes', 'integer', 'min:0']];

        return ['reason' => ['sometimes', 'nullable', 'string', 'max:500'], ...match (true) {
            $this->route('connector') instanceof Connector => [...$display, 'is_active' => ['sometimes', 'boolean'], 'is_featured' => ['sometimes', 'boolean'], 'category' => ['sometimes', 'string', 'max:40']],
            $this->route('category') instanceof NodeCategory => [...$display, 'status' => ['sometimes', Rule::in(['operational', 'degraded', 'outage', 'maintenance'])], 'status_note' => ['sometimes', 'nullable', 'string', 'max:300'], 'functions' => ['sometimes', 'nullable', 'array'], 'functions.*' => ['string', 'exists:catalog_functions,slug'], 'vendor' => ['sometimes', 'nullable', 'string', 'exists:catalog_vendors,slug']],
            $this->route('node') instanceof CustomNode => ['is_active' => ['required', 'boolean']],
            $this->route('template') instanceof Template => [...$display, 'is_featured' => ['sometimes', 'boolean'], 'category' => ['sometimes', 'nullable', 'string', 'max:60']],
            default => [],
        }];
    }

    /**
     * Get the changes given.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        /** @var array<string, mixed> */
        return $this->safe()->except('reason');
    }

    /** Get the reason given, if any. */
    public function reasonGiven(): ?string
    {
        return $this->filled('reason') ? $this->string('reason')->toString() : null;
    }
}
