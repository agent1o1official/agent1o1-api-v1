<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use App\Enums\Channels\ChannelAccountStatus;
use App\Services\Channels\ChannelDestinations;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate renaming, pausing or re-pointing an account. */
final class UpdateChannelAccountRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::enum(ChannelAccountStatus::class)],
            'destination' => ['sometimes', 'nullable', 'string', Rule::in(resolve(ChannelDestinations::class)->keys())],
            'destination_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
