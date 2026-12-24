<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Enums\Admin\ProviderModelKind;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Validation\Rule;

/**
 * The discovery screen's filters, validated the same way whether they come
 * from the list's query string or a bulk action's `filter` body.
 */
final class DiscoveryFilterRules
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(string $prefix = ''): array
    {
        return [
            "{$prefix}provider" => ['sometimes', 'array', 'max:50'],
            "{$prefix}provider.*" => ['string', 'max:60'],
            "{$prefix}brand" => ['sometimes', 'array', 'max:50'],
            "{$prefix}brand.*" => ['string', 'max:60'],
            "{$prefix}kind" => ['sometimes', 'array'],
            "{$prefix}kind.*" => [Rule::in([...array_column(ProviderModelKind::cases(), 'value'), 'all'])],
            "{$prefix}status" => ['sometimes', Rule::in(ProviderModelFilter::STATUSES)],
            "{$prefix}q" => ['sometimes', 'nullable', 'string', 'max:120'],
            "{$prefix}tool_use" => ['sometimes', 'nullable', 'boolean'],
            "{$prefix}vision" => ['sometimes', 'nullable', 'boolean'],
            "{$prefix}reasoning" => ['sometimes', 'nullable', 'boolean'],
            "{$prefix}free" => ['sometimes', 'nullable', 'boolean'],
            "{$prefix}min_context" => ['sometimes', 'nullable', 'integer', 'min:0'],
            "{$prefix}max_input_price" => ['sometimes', 'nullable', 'numeric', 'min:0'],
            "{$prefix}max_output_price" => ['sometimes', 'nullable', 'numeric', 'min:0'],
            "{$prefix}canonical_key" => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The validated filters, typed: "1"/"0" become booleans, empty values go.
     *
     * @param  array<string, mixed>  $input
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $filters = [];

        foreach (['provider', 'brand', 'kind'] as $list) {
            if (isset($input[$list]) && is_array($input[$list]) && $input[$list] !== []) {
                $filters[$list] = array_values($input[$list]);
            }
        }

        foreach (['status', 'q', 'canonical_key'] as $text) {
            if (isset($input[$text]) && $input[$text] !== '') {
                $filters[$text] = Cast::string($input[$text]);
            }
        }

        foreach (['tool_use', 'vision', 'reasoning', 'free'] as $flag) {
            if (isset($input[$flag]) && $input[$flag] !== '') {
                $filters[$flag] = filter_var($input[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }

        if (isset($input['min_context'])) {
            $filters['min_context'] = Cast::int($input['min_context']);
        }

        foreach (['max_input_price', 'max_output_price'] as $price) {
            if (isset($input[$price])) {
                $filters[$price] = Cast::float($input[$price]);
            }
        }

        return $filters;
    }
}
