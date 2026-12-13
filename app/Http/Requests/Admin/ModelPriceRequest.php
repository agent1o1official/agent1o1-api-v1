<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Ai\ModelPriceSource;
use App\Enums\Ai\ModelPriceStatus;
use Illuminate\Validation\Rule;
use Override;

/** Validate a model's price per million tokens, which needs a reason and a fresh code. */
final class ModelPriceRequest extends StepUpRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $rate = ['nullable', 'numeric', 'min:0', 'max:100000'];

        return [
            ...parent::rules(),
            'provider' => ['required', 'string', 'max:40'],
            'model_id' => ['required', 'string', 'max:160'],
            'input_per_mtok' => ['required', 'numeric', 'min:0', 'max:100000'],
            'output_per_mtok' => ['required', 'numeric', 'min:0', 'max:100000'],
            'cache_read_per_mtok' => $rate,
            'cache_write_per_mtok' => $rate,
            'long_context_threshold' => ['nullable', 'integer', 'min:1'],
            'long_input_per_mtok' => $rate,
            'long_output_per_mtok' => $rate,
            'source' => ['required', Rule::enum(ModelPriceSource::class)],
            'status' => ['nullable', Rule::enum(ModelPriceStatus::class)],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Get the price given.
     *
     * @return array<string, mixed>
     */
    public function price(): array
    {
        /** @var array<string, mixed> */
        return $this->safe()->except(['reason', 'totp_code']);
    }
}
