<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use App\Models\Channels\ChannelAccount;
use App\Services\Channels\ChannelManager;
use Illuminate\Foundation\Http\FormRequest;

/** Validate the new keys of an account: any of the ones it was connected with; those left out stay as they are. */
final class ReplaceChannelCredentialsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $account = $this->route('account');
        $rules = ['credentials' => ['required', 'array']];

        if ($account instanceof ChannelAccount) {
            foreach (resolve(ChannelManager::class)->for($account->kind)->credentialRules() as $field => $fieldRules) {
                $rules["credentials.{$field}"] = ['sometimes', ...$fieldRules];
            }
        }

        return $rules;
    }

    /**
     * Get the new keys.
     *
     * @return array<string, mixed>
     */
    public function credentials(): array
    {
        /** @var array<string, mixed> $credentials */
        $credentials = $this->safe()->array('credentials');

        return $credentials;
    }
}
