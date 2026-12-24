<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Exceptions\Billing\ReferralRefused;
use App\Models\Auth\User;
use App\Models\Billing\ReferralCode;
use App\Services\Billing\Referrals\ReferralCodes;

/** Change the words in a member's referral link, or the workspace its rewards go to. */
final readonly class UpdateReferralCode
{
    public function __construct(private ReferralCodes $codes) {}

    /**
     * Save what is given; choosing the words needs a programme that allows it.
     *
     * @param  array{code?: string, reward_workspace_id?: ?string}  $changes
     *
     * @throws ReferralRefused
     */
    public function handle(User $user, array $changes): ReferralCode
    {
        $code = $this->codes->for($user);

        if (isset($changes['code'])) {
            if ($this->codes->programFor($code)?->allow_custom_codes !== true) {
                throw new ReferralRefused('Choosing your own link isn\'t open right now.');
            }

            $this->codes->rename($code, $changes['code'], byMember: true);
        }

        if (array_key_exists('reward_workspace_id', $changes)) {
            $code->update(['reward_workspace_id' => $changes['reward_workspace_id']]);
        }

        return $code;
    }
}
