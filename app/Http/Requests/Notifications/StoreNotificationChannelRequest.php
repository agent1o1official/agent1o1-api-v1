<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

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

    /**
     * Get the channel attributes the request sets.
     *
     * @return array<string, mixed>
     */
    public function channelAttributes(): array
    {
        $attributes = [];

        foreach (['type', 'name', 'config', 'is_active'] as $key) {
            if ($this->has($key)) {
                $attributes[$key] = $this->validated($key);
            }
        }

        return $attributes;
    }
}
