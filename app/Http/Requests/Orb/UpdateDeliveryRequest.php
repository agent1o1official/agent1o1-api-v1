<?php

declare(strict_types=1);

namespace App\Http\Requests\Orb;

use Illuminate\Foundation\Http\FormRequest;

/** Validate where decisions and task updates go: a conversation id each, or null for where the member last wrote from. */
final class UpdateDeliveryRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'routes' => ['required', 'array'],
            'routes.decision' => ['present', 'nullable', 'uuid'],
            'routes.task_update' => ['present', 'nullable', 'uuid'],
        ];
    }

    /**
     * Get the routes asked for.
     *
     * @return array<string, ?string>
     */
    public function routes(): array
    {
        return [
            'decision' => $this->filled('routes.decision') ? $this->string('routes.decision')->toString() : null,
            'task_update' => $this->filled('routes.task_update') ? $this->string('routes.task_update')->toString() : null,
        ];
    }
}
