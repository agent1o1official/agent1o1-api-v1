<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Foundation\Http\FormRequest;

/** Validate what conversations are scored on. */
final class ScoringSettingsRequest extends FormRequest
{
    private const string KEY = 'regex:/^[a-z][a-z0-9_]{0,63}$/';

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['sometimes', 'boolean:strict'],
            'sentiment_affects_grade' => ['sometimes', 'boolean:strict'],
            'sentiment_enabled' => ['sometimes', 'boolean:strict'],
            'sentiment_guidance' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'criteria' => ['sometimes', 'array', 'max:30'],
            'criteria.*.key' => ['required', 'string', 'distinct', self::KEY],
            'criteria.*.name' => ['required', 'string', 'max:255'],
            'criteria.*.description' => ['required', 'string', 'max:2000'],
            'criteria.*.alert' => ['sometimes', 'boolean:strict'],
            'tags' => ['sometimes', 'array', 'max:50'],
            'tags.*.name' => ['required', 'string', 'distinct', 'max:64'],
            'tags.*.description' => ['required', 'string', 'max:500'],
            'data_points' => ['sometimes', 'array', 'max:40'],
            'data_points.*.key' => ['required', 'string', 'distinct', self::KEY],
            'data_points.*.name' => ['required', 'string', 'max:255'],
            'data_points.*.description' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * Get the changes, with every criterion saying whether it alerts.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        $changes = Cast::array($this->validated());

        if (isset($changes['criteria'])) {
            $changes['criteria'] = array_map(fn (array $criterion): array => ['alert' => false, ...$criterion], Cast::rows($changes['criteria']));
        }

        return $changes;
    }
}
