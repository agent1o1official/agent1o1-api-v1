<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Billing\ReferralProgram;
use Illuminate\Support\Facades\DB;

/** Put a referral programme's rules in the order they are checked. */
final class ReorderReferralRules
{
    /**
     * Give each rule its place in the list.
     *
     * @param  list<string>  $ruleIds
     */
    public function handle(ReferralProgram $program, array $ruleIds): void
    {
        DB::transaction(function () use ($program, $ruleIds): void {
            foreach ($ruleIds as $position => $id) {
                $program->rules()->whereKey($id)->update(['sort_order' => $position]);
            }
        });
    }
}
