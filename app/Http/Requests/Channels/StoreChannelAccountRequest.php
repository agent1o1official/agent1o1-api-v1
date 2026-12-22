<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use App\Enums\Channels\ChannelKind;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelDestinations;
use App\Services\Channels\ChannelManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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

    /**
     * Refuse handing messages to an agent deployment of another workspace.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $workspace = $this->route('workspace');

            if ($workspace instanceof Workspace && ! self::isOwnDestination($workspace->id, $this->input('destination'), $this->input('destination_id'))) {
                $validator->errors()->add('destination_id', 'That agent deployment isn\'t in this workspace.');
            }
        }];
    }

    /** Determine whether a destination's id is the workspace's to name; only an agent's names a record. */
    public static function isOwnDestination(string $workspaceId, mixed $destination, mixed $id): bool
    {
        if ($destination !== 'agent' || $id === null || $id === '') {
            return true;
        }

        return is_string($id) && Str::isUuid($id) && DB::table('agent_deployments')->where('id', $id)->where('workspace_id', $workspaceId)->exists();
    }
}
