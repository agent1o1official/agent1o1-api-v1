<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use App\Enums\Channels\ChannelKind;
use App\Services\Channels\ChannelDestinations;
use App\Services\Channels\ChannelManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate connecting an account: its service, a name, the service's own credentials, and where its messages go. */
final class StoreChannelAccountRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $kind = ChannelKind::tryFrom($this->string('kind')->toString());
        $channels = resolve(ChannelManager::class);
        $credentials = [];

        if ($kind instanceof ChannelKind && $channels->supports($kind)) {
            foreach ($channels->for($kind)->credentialRules() as $field => $rules) {
                $credentials["credentials.{$field}"] = $rules;
            }
        }

        return [
            'kind' => ['required', Rule::enum(ChannelKind::class)],
            'name' => ['nullable', 'string', 'max:255'],
            'credentials' => ['present', 'array'],
            'destination' => ['nullable', 'string', Rule::in(resolve(ChannelDestinations::class)->keys())],
            'destination_id' => ['nullable', 'string', 'max:64'],
            ...$credentials,
        ];
    }
}
