<?php

declare(strict_types=1);

namespace App\Http\Requests\Workspaces;

use App\Enums\Workspaces\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate an invitation. */
final class InviteMemberRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)->only(Role::assignable())],
            'personal_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
