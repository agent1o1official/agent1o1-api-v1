<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Admin\SuperAdminRole;
use Illuminate\Validation\Rule;
use Override;

/** Validate a role change. */
final class ChangeSuperAdminRoleRequest extends StepUpRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [...parent::rules(), 'role' => ['required', Rule::enum(SuperAdminRole::class)]];
    }

    /** Get the role given. */
    public function role(): SuperAdminRole
    {
        return $this->enum('role', SuperAdminRole::class) ?? SuperAdminRole::Viewer;
    }
}
