<?php

declare(strict_types=1);

namespace App\Http\Requests\Workspaces;

use App\Concerns\ConfirmsIdentity;
use App\Models\Workspaces\Workspace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** Validate who a workspace goes to, and that its owner is really asking. */
final class TransferOwnershipRequest extends FormRequest
{
    use ConfirmsIdentity;

    /** Determine whether the user may give the workspace away, before their password or code is looked at. */
    public function authorize(): bool
    {
        return Gate::allows('transferOwnership', $this->route('workspace'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Exists|string>>
     */
    public function rules(): array
    {
        $workspace = $this->route('workspace');

        return [
            'user_id' => [
                'bail',
                'required',
                'uuid',
                Rule::exists('workspace_members', 'user_id')
                    ->where('workspace_id', $workspace instanceof Workspace ? $workspace->id : null)
                    ->whereNot('user_id', (string) $this->user()?->id),
            ],
            ...$this->identityRules(),
        ];
    }

    /**
     * Get the messages for the rules that need their own wording.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['user_id.exists' => 'Choose another member of this workspace.'];
    }
}
