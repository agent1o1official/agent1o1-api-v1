<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Referrals\ReferralCodes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a member's own referral link words, or the workspace of theirs that rewards go to. */
final class UpdateReferralRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->user();

        return [
            'code' => ['sometimes', 'string', 'regex:'.ReferralCodes::PATTERN],
            'reward_workspace_id' => ['sometimes', 'nullable', 'uuid', Rule::exists((new Workspace)->getTable(), 'id')->where('owner_id', $user instanceof User ? $user->id : null)],
        ];
    }
}
