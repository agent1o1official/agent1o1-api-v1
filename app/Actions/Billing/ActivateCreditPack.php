<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Notifications\SendNotification;
use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\CreditPackStatus;
use App\Models\Billing\CreditPack;
use App\Notifications\Billing\CreditPackPurchased;
use App\Services\Billing\Credits\CreditWallet;
use Illuminate\Support\Facades\DB;

/** Give a paid credit pack's credits to its workspace. */
final readonly class ActivateCreditPack
{
    public function __construct(
        private CreditWallet $wallet,
        private SendNotification $sendNotification,
    ) {}

    /** Add the credits as a top-up that never expires; doing it twice adds them once. */
    public function handle(CreditPack $pack): void
    {
        $activated = DB::transaction(function () use ($pack): bool {
            // The row decides, so a second confirmation or a refund that got there first is seen.
            $locked = CreditPack::query()->whereKey($pack->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CreditPackStatus::Pending) {
                return false;
            }

            $this->wallet->grant($locked->workspace, CreditGrantSource::Topup, $locked->credits_amount, [
                'idempotency_key' => "pack:{$locked->id}",
                'reference' => $locked,
                'payment_reference' => $locked->payment_reference,
                'granted_by' => $locked->purchased_by,
                'reason' => "Credit pack: {$locked->pack_key}",
            ]);

            $locked->update(['status' => CreditPackStatus::Active, 'purchased_at' => now()]);
            $pack->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($activated) {
            $this->sendNotification->handle($pack->workspace->ownersAndAdmins(), new CreditPackPurchased($pack->workspace, $pack->credits_amount));
        }
    }
}
