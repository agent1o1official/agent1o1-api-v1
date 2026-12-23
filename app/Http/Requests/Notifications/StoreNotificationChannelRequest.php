<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Data\Notifications\ChannelDetails;
use App\Enums\Notifications\ChannelType;
use App\Rules\SafeOutboundUrl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate a notification channel; its URL must be public, and is optional on an update. */
final class StoreNotificationChannelRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'type' => [$creating ? 'required' : 'prohibited', Rule::enum(ChannelType::class)],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:100'],
            'config' => [$creating ? 'required' : 'sometimes', 'array'],
            'config.url' => ['required_with:config', 'url', 'max:2000', new SafeOutboundUrl],
            'config.headers' => ['sometimes', 'array', 'max:10'],
            'config.headers.*' => ['string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** Get what to save on the channel. */
    public function toData(): ChannelDetails
    {
        /** @var ?array{url: string, headers?: array<string, string>} $config */
        $config = $this->validated('config');

        return new ChannelDetails(
            type: $this->enum('type', ChannelType::class),
            name: $this->filled('name') ? $this->string('name')->toString() : null,
            config: $config,
            isActive: $this->has('is_active') ? $this->boolean('is_active') : null,
        );
    }
}
