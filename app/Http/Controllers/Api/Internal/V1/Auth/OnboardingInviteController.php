<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Enums\Workspaces\Role;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Auth\Onboarding;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Invite teammates during onboarding. */
final readonly class OnboardingInviteController
{
    public function __construct(private Onboarding $onboarding) {}

    /** Invite them. */
    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['emails' => ['required', 'array', 'min:1', 'max:20'], 'emails.*' => ['email:rfc', 'distinct', 'max:255'], 'role' => ['sometimes', Rule::enum(Role::class)->only(Role::assignable())], 'personal_note' => ['nullable', 'string', 'max:1000']]);

        return ApiResponse::success($this->onboarding->inviteTeam($user, array_values(array_map(strval(...), array_filter($request->array('emails'), is_string(...)))), Role::from($request->string('role', Role::Member->value)->toString()), $request->string('personal_note')->trim()->toString() ?: null));
    }
}
