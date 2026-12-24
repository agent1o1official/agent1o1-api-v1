<?php

declare(strict_types=1);

namespace App\Http\Requests\Workspaces;

use App\Enums\Workspaces\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate a role change. */
final class UpdateMemberRoleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(Role::class)->only(Role::assignable())],
        ];
    }
}
