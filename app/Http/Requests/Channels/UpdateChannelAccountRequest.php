<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use App\Enums\Channels\ChannelAccountStatus;
use App\Enums\Channels\ChannelKind;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\ChannelDestinations;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'template_name' => [$this->isWhatsApp() ? 'sometimes' : 'prohibited', 'nullable', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'template_language' => [$this->isWhatsApp() ? 'sometimes' : 'prohibited', 'nullable', 'string', 'max:15', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/'],
            'answers_groups' => [$this->isKind(ChannelKind::Telegram) ? 'sometimes' : 'prohibited', 'boolean:strict'],
            'allow_chat_approvals' => [$this->isKind(ChannelKind::Slack) || $this->isKind(ChannelKind::Teams) || $this->isKind(ChannelKind::Discord) || $this->isKind(ChannelKind::Telegram) ? 'sometimes' : 'prohibited', 'boolean:strict'],
        ];
    }

    /**
     * Refuse handing messages to an agent deployment of another workspace.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $account = $this->route('account');

            if (! $account instanceof ChannelAccount || (! $this->has('destination') && ! $this->has('destination_id'))) {
                return;
            }

            $destination = $this->has('destination') ? $this->input('destination') : $account->destination;
            $id = $this->has('destination_id') ? $this->input('destination_id') : $account->destination_id;

            if (! StoreChannelAccountRequest::isOwnDestination($account->workspace_id, $destination, $id)) {
                $validator->errors()->add('destination_id', 'That agent deployment isn\'t in this workspace.');
            }
        }];
    }

    /** Determine whether the account is of a kind. */
    private function isKind(ChannelKind $kind): bool
    {
        $account = $this->route('account');

        return $account instanceof ChannelAccount && $account->kind === $kind;
    }

    /** Determine whether the account is a WhatsApp number, whose reply template can change. */
    private function isWhatsApp(): bool
    {
        return $this->isKind(ChannelKind::WhatsApp);
    }

    /**
     * Get the changes to the account itself.
     *
     * @return array<string, mixed>
     */
    public function accountChanges(): array
    {
        /** @var array<string, mixed> $changes */
        $changes = $this->safe()->except(['template_name', 'template_language', 'answers_groups', 'allow_chat_approvals']);
        $account = $this->route('account');
        $flags = array_map(boolval(...), $this->safe()->only(['answers_groups', 'allow_chat_approvals']));

        if ($flags !== [] && $account instanceof ChannelAccount) {
            $changes['settings'] = [...$account->settings ?? [], ...$flags];
        }

        return $changes;
    }

    /**
     * Get the changes to its stored settings, merged over what it has.
     *
     * @return ?array<string, mixed>
     */
    public function credentialChanges(ChannelAccount $account): ?array
    {
        if (! $this->has('template_name')) {
            return null;
        }

        $name = $this->filled('template_name') ? $this->string('template_name')->toString() : null;

        return [...$account->credentials ?? [], 'template_name' => $name, 'template_language' => $name === null ? null : ($this->filled('template_language') ? $this->string('template_language')->toString() : 'en')];
    }
}
